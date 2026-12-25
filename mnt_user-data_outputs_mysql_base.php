<?php
// À REMPLACER : choisissez votre adresse e-mail de connexion et un mot de passe long
const EMAIL_ADMIN = "";
const MOT_DE_PASSE = "";
const CHAMPS = ["nom", "prenom", "tel", "wilaya", "commune", "type", "colis"];
const STATUTS = ["En préparation", "Expédié", "En livraison", "Livré", "Annulé"];

// À REMPLACER : les informations MySQL données par votre hébergeur
const DB_HOTE = "localhost";
const DB_NOM = "";
const DB_UTILISATEUR = "";
const DB_MOT_DE_PASSE = "";
$db = new PDO("mysql:host=" . DB_HOTE . ";dbname=" . DB_NOM . ";charset=utf8mb4", DB_UTILISATEUR, DB_MOT_DE_PASSE);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE IF NOT EXISTS commandes (code VARCHAR(20) PRIMARY KEY, date TEXT, nom TEXT, prenom TEXT, tel TEXT, wilaya TEXT, commune TEXT, type TEXT, colis TEXT, statut TEXT) DEFAULT CHARSET=utf8mb4");

$db->exec("CREATE TABLE IF NOT EXISTS entreprises (id INT AUTO_INCREMENT PRIMARY KEY, date TEXT, entreprise TEXT, nom TEXT, prenom TEXT, tel TEXT, email TEXT, wilaya TEXT, utilisateur VARCHAR(190) UNIQUE, mdp VARCHAR(255)) DEFAULT CHARSET=utf8mb4");

function json($d) { header("Content-Type: application/json"); echo json_encode($d); exit; }
function h($t) { return htmlspecialchars((string) $t, ENT_QUOTES, "UTF-8"); }
function texte($t) { return is_string($t) ? mb_substr(trim($t), 0, 500) : ""; }

if (!isset($_GET["admin"])) {
  if (isset($_POST["inscription"])) {
    $e = array_map(fn($c) => texte($_POST[$c] ?? ""), ["entreprise", "nom", "prenom", "tel", "email", "wilaya"]);
    $e[4] = strtolower($e[4]);
    $e[] = $e[4]; // l’e-mail sert aussi d’identifiant de connexion
    $mdp = is_string($_POST["mdp"] ?? null) ? $_POST["mdp"] : "";
    if (in_array("", $e, true) || !filter_var($e[4], FILTER_VALIDATE_EMAIL)
        || strlen($e[4]) > 190 || strlen($mdp) < 8 || strlen($mdp) > 200) json(["ok" => false, "err" => "invalid"]);
    $q = $db->prepare("SELECT 1 FROM entreprises WHERE utilisateur = ?");
    $q->execute([$e[6]]);
    if ($q->fetchColumn()) json(["ok" => false, "err" => "exists"]);
    $db->prepare("INSERT INTO entreprises (date, entreprise, nom, prenom, tel, email, wilaya, utilisateur, mdp) VALUES (?,?,?,?,?,?,?,?,?)")
       ->execute(array_merge([date("Y-m-d H:i")], $e, [password_hash($mdp, PASSWORD_DEFAULT)]));
    json(["ok" => true]);
  }
  if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $v = array_map(fn($c) => texte($_POST[$c] ?? ""), CHAMPS);
    if (in_array("", array_slice($v, 0, 5), true)) json(["ok" => false]);
    $code = "EE-" . strtoupper(bin2hex(random_bytes(4)));
    $db->prepare("INSERT INTO commandes VALUES (?,?,?,?,?,?,?,?,?,?)")
       ->execute(array_merge([$code, date("Y-m-d H:i")], $v, [STATUTS[0]]));
    json(["ok" => true, "code" => $code]);
  }
  $q = $db->prepare("SELECT statut FROM commandes WHERE code = ?");
  $q->execute([texte($_GET["code"] ?? "")]);
  $s = $q->fetchColumn();
  json($s ? ["ok" => true, "statut" => $s] : ["ok" => false]);
}

session_start(["cookie_httponly" => true, "cookie_samesite" => "Strict"]);
$erreur = false;
if (isset($_POST["mdp"])) {
  sleep(1);
  if (EMAIL_ADMIN !== "" && MOT_DE_PASSE !== ""
      && hash_equals(strtolower(EMAIL_ADMIN), strtolower(trim((string) ($_POST["email"] ?? ""))))
      && hash_equals(MOT_DE_PASSE, (string) $_POST["mdp"])) {
    session_regenerate_id(true);
    $_SESSION["jeton"] = bin2hex(random_bytes(16));
  } else {
    $erreur = true;
  }
}
echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mes clients</title><style>body{font-family:system-ui;margin:20px}.login{max-width:340px;margin:60px auto;padding:28px;border:1px solid #ccd;border-radius:12px;box-shadow:0 4px 20px #1446e022}.login h1{margin:0 0 18px}.login input,.login button{display:block;width:100%;padding:12px;margin-bottom:12px;font:inherit;border-radius:8px;box-sizing:border-box}.login input{border:1px solid #99a}.login button{border:0;background:#1446e0;color:#fff;font-weight:700;cursor:pointer}.err{color:#b00020}h1{color:#1446e0}div{overflow-x:auto}td,th{border:1px solid #ccd;padding:8px;text-align:left}table{border-collapse:collapse}</style>';
if (empty($_SESSION["jeton"])) {
  echo '<form class="login" method="post"><h1>Connexion</h1><input type="email" name="email" placeholder="E-mail" autocomplete="email" required><input type="password" name="mdp" placeholder="Mot de passe" autocomplete="current-password" required>';
  if ($erreur) echo '<p class="err">E-mail ou mot de passe incorrect.</p>';
  echo '<button>Se connecter</button></form>';
  exit;
}
if (isset($_POST["statut"]) && hash_equals($_SESSION["jeton"], (string) ($_POST["jeton"] ?? "")) && in_array($_POST["statut"], STATUTS, true)) {
  $db->prepare("UPDATE commandes SET statut = ? WHERE code = ?")->execute([$_POST["statut"], texte($_POST["code"] ?? "")]);
}
echo "<h1>Mes clients</h1><div><table><tr><th>Date<th>Nom<th>Prénom<th>Téléphone<th>Wilaya<th>Commune<th>Type<th>Description<th>Suivi<th>Statut</tr>";
foreach ($db->query("SELECT * FROM commandes ORDER BY date DESC") as $l) {
  echo "<tr>";
  foreach (array_merge(["date"], CHAMPS, ["code"]) as $c) echo "<td>" . h($l[$c]);
  echo '<td><form method="post"><input type="hidden" name="jeton" value="' . h($_SESSION["jeton"]) . '"><input type="hidden" name="code" value="' . h($l["code"]) . '"><select name="statut">';
  foreach (STATUTS as $s) echo "<option" . ($s === $l["statut"] ? " selected" : "") . ">" . h($s) . "</option>";
  echo "</select> <button>OK</button></form>";
}
echo "</table></div><h1>Entreprises inscrites</h1><div><table><tr><th>Date<th>Entreprise<th>Nom<th>Prénom<th>Téléphone<th>E-mail<th>Wilaya</tr>";
foreach ($db->query("SELECT * FROM entreprises ORDER BY date DESC") as $l) {
  echo "<tr>";
  foreach (["date", "entreprise", "nom", "prenom", "tel", "email", "wilaya"] as $c) echo "<td>" . h($l[$c]);
}
echo "</table></div>";
