<?php
// À REMPLACER : choisissez votre adresse e-mail de connexion et un mot de passe long
const EMAIL_ADMIN = "";
const MOT_DE_PASSE = "";
const CHAMPS = ["nom", "prenom", "tel", "wilaya", "commune", "type", "colis"];
const TYPES = ["Documents", "Vêtements et chaussures", "Électronique", "Cosmétiques", "Produits alimentaires", "Objet fragile", "Autre"];
const ETATS = ["En préparation", "Expédié", "En livraison", "Livré", "Annulé"];
const STATUTS = ["En préparation", "Expédié", "En livraison", "Livré", "Annulé"];

// À REMPLACER : les informations MySQL données par votre hébergeur
const DB_HOTE = "localhost";
const DB_NOM = "easy_marketing";
const DB_UTILISATEUR = "root";
const DB_MOT_DE_PASSE = "";
$db = new PDO("mysql:host=" . DB_HOTE . ";dbname=" . DB_NOM . ";charset=utf8mb4", DB_UTILISATEUR, DB_MOT_DE_PASSE);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE IF NOT EXISTS commandes (code VARCHAR(20) PRIMARY KEY, date TEXT, nom TEXT, prenom TEXT, tel TEXT, wilaya TEXT, commune TEXT, type TEXT, colis TEXT, statut TEXT) DEFAULT CHARSET=utf8mb4");

$db->exec("CREATE TABLE IF NOT EXISTS entreprises (id INT AUTO_INCREMENT PRIMARY KEY, date TEXT, entreprise TEXT, nom TEXT, prenom TEXT, tel TEXT, email TEXT, wilaya TEXT, utilisateur VARCHAR(190) UNIQUE, mdp VARCHAR(255)) DEFAULT CHARSET=utf8mb4");

$db->exec("CREATE TABLE IF NOT EXISTS livraisons (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(100) NOT NULL, prenom VARCHAR(100) NOT NULL, telephone VARCHAR(30) NOT NULL, wilaya VARCHAR(60) NOT NULL, commune VARCHAR(80) NOT NULL, adresse VARCHAR(255) NOT NULL DEFAULT '', type_colis VARCHAR(40) NOT NULL DEFAULT '', prix INT UNSIGNED NOT NULL DEFAULT 0, etat_livraison ENUM('En préparation','Expédié','En livraison','Livré','Annulé') NOT NULL DEFAULT 'En préparation') DEFAULT CHARSET=utf8mb4");
// Ajoute la colonne adresse si le tableau a été créé avant
if (!$db->query("SHOW COLUMNS FROM livraisons LIKE 'adresse'")->fetch()) {
  $db->exec("ALTER TABLE livraisons ADD COLUMN adresse VARCHAR(255) NOT NULL DEFAULT '' AFTER commune");
}
if (!$db->query("SHOW COLUMNS FROM livraisons LIKE 'type_colis'")->fetch()) {
  $db->exec("ALTER TABLE livraisons ADD COLUMN type_colis VARCHAR(40) NOT NULL DEFAULT '' AFTER adresse");
}
if (!$db->query("SHOW COLUMNS FROM livraisons LIKE 'prix'")->fetch()) {
  $db->exec("ALTER TABLE livraisons ADD COLUMN prix INT UNSIGNED NOT NULL DEFAULT 0 AFTER type_colis");
}

$db->exec("CREATE TABLE IF NOT EXISTS admin_site (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL, mdp VARCHAR(255) NOT NULL) DEFAULT CHARSET=utf8mb4");

$db->exec("CREATE TABLE IF NOT EXISTS suivi_etats (id INT AUTO_INCREMENT PRIMARY KEY, livraison_id INT NOT NULL, etat VARCHAR(40) NOT NULL, date_changement DATETIME NOT NULL, INDEX (livraison_id)) DEFAULT CHARSET=utf8mb4");
function noter($db, $id, $etat) {
  $db->prepare("INSERT INTO suivi_etats (livraison_id, etat, date_changement) VALUES (?, ?, NOW())")->execute([$id, $etat]);
}

function json($d) { header("Content-Type: application/json"); echo json_encode($d); exit; }
function h($t) { return htmlspecialchars((string) $t, ENT_QUOTES, "UTF-8"); }
function texte($t) { return is_string($t) ? (function_exists("mb_substr") ? mb_substr(trim($t), 0, 500) : substr(trim($t), 0, 500)) : ""; }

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
  if (isset($_GET["tel"])) {
    // Suivi par numéro de téléphone : seul l'état de livraison est renvoyé, jamais le nom ni l'adresse
    usleep(500000);
    $chiffres = preg_replace("/\\D/", "", (string) $_GET["tel"]);
    if (strlen($chiffres) < 9 || strlen($chiffres) > 15) json(["ok" => false, "err" => "invalid"]);
    $q = $db->prepare("SELECT id, etat_livraison FROM livraisons
      WHERE RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(telephone, ' ', ''), '-', ''), '.', ''), '+', ''), 9) = ? ORDER BY id DESC LIMIT 5");
    $q->execute([substr($chiffres, -9)]);
    json(["ok" => true, "items" => array_map(fn($r) => ["id" => (int) $r["id"], "etat" => $r["etat_livraison"]], $q->fetchAll(PDO::FETCH_ASSOC))]);
  }
  $q = $db->prepare("SELECT statut FROM commandes WHERE code = ?");
  $q->execute([texte($_GET["code"] ?? "")]);
  $s = $q->fetchColumn();
  json($s ? ["ok" => true, "statut" => $s] : ["ok" => false]);
}

session_start(["cookie_httponly" => true, "cookie_samesite" => "Strict"]);
if (($_POST["action"] ?? "") === "deconnexion" && isset($_SESSION["jeton"]) && hash_equals($_SESSION["jeton"], (string) ($_POST["jeton"] ?? ""))) {
  $_SESSION = [];
  session_destroy();
  header("Location: base.php?admin");
  exit;
}
$erreur = false;
// Premier démarrage sur votre ordinateur : si aucun e-mail n'est écrit plus haut, on crée le compte ici
$local = in_array($_SERVER["REMOTE_ADDR"] ?? "", ["127.0.0.1", "::1"], true);
$admin = EMAIL_ADMIN === "" ? $db->query("SELECT email, mdp FROM admin_site LIMIT 1")->fetch(PDO::FETCH_ASSOC) : false;
$configurer = EMAIL_ADMIN === "" && !$admin && $local;
if (isset($_POST["mdp"])) {
  sleep(1);
  $em = strtolower(trim((string) ($_POST["email"] ?? "")));
  $pw = (string) $_POST["mdp"];
  $ok = false;
  if ($configurer) {
    if (filter_var($em, FILTER_VALIDATE_EMAIL) && strlen($em) <= 190 && strlen($pw) >= 8 && strlen($pw) <= 200) {
      $db->prepare("INSERT INTO admin_site (email, mdp) VALUES (?, ?)")->execute([$em, password_hash($pw, PASSWORD_DEFAULT)]);
      $ok = true;
    }
  } elseif (EMAIL_ADMIN !== "" && MOT_DE_PASSE !== ""
      && hash_equals(strtolower(EMAIL_ADMIN), $em) && hash_equals(MOT_DE_PASSE, $pw)) {
    $ok = true;
  } elseif ($admin && hash_equals(strtolower($admin["email"]), $em) && password_verify($pw, $admin["mdp"])) {
    $ok = true;
  }
  if ($ok) {
    session_regenerate_id(true);
    $_SESSION["jeton"] = bin2hex(random_bytes(16));
  } else {
    $erreur = true;
  }
}
echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mes clients</title><style>body{font-family:system-ui;margin:20px}.login{max-width:340px;margin:60px auto;padding:28px;border:1px solid #ccd;border-radius:12px;box-shadow:0 4px 20px #1446e022}.login h1{margin:0 0 18px;color:#1446e0}.login input,.login button{display:block;width:100%;padding:12px;margin-bottom:12px;font:inherit;border-radius:8px;box-sizing:border-box}.login input{border:1px solid #99a}.login button{border:0;background:#1446e0;color:#fff;font-weight:700;cursor:pointer}.err{color:#b00020}h1{color:#e65100}a{color:#c24e00}div{overflow-x:auto}td,th{border:1px solid #f0b27a;padding:8px;text-align:left}th{background:#ff8a00;color:#000}tr:nth-child(even) td{background:#fff4e6}table{border-collapse:collapse}</style>';
if (empty($_SESSION["jeton"])) {
  echo '<form class="login" method="post"><h1>' . ($configurer ? 'Créer votre compte' : 'Connexion') . '</h1><input type="email" name="email" placeholder="E-mail" autocomplete="email" required><input type="password" name="mdp" placeholder="Mot de passe" autocomplete="current-password" required minlength="' . ($configurer ? 8 : 1) . '">';
  if ($configurer) echo '<p>Première utilisation : choisissez votre e-mail et un mot de passe (8 caractères minimum).</p>';
  if ($erreur) echo '<p class="err">' . ($configurer ? 'Vérifiez l’e-mail et le mot de passe (8 caractères minimum).' : 'E-mail ou mot de passe incorrect.') . '</p>';
  echo '<button>' . ($configurer ? 'Créer et entrer' : 'Se connecter') . '</button></form>';
  exit;
}
$msg = "";
$jetonOk = hash_equals($_SESSION["jeton"], (string) ($_POST["jeton"] ?? ""));
if ($jetonOk && ($_POST["action"] ?? "") === "ajouter") {
  $v = array_map(fn($c) => texte($_POST[$c] ?? ""), ["nom", "prenom", "telephone", "wilaya", "commune", "adresse", "type_colis", "prix"]);
  if (!in_array("", $v, true) && in_array($v[6], TYPES, true) && ctype_digit($v[7]) && strlen($v[7]) <= 9) {
    $v[] = in_array($_POST["etat"] ?? "", ETATS, true) ? $_POST["etat"] : ETATS[0];
    $db->prepare("INSERT INTO livraisons (nom, prenom, telephone, wilaya, commune, adresse, type_colis, prix, etat_livraison) VALUES (?,?,?,?,?,?,?,?,?)")->execute($v);
    noter($db, (int) $db->lastInsertId(), $v[8]);
  }
}
if ($jetonOk && ($_POST["action"] ?? "") === "modifier") {
  $e = in_array($_POST["etat"] ?? "", ETATS, true) ? $_POST["etat"] : null;
  $v = array_map(fn($c) => texte($_POST[$c] ?? ""), ["nom", "prenom", "telephone", "wilaya", "commune", "adresse", "type_colis", "prix"]);
  if (!in_array("", $v, true) && in_array($v[6], TYPES, true) && ctype_digit($v[7]) && strlen($v[7]) <= 9) {
    $idm = (int) ($_POST["id"] ?? 0);
    $av = $db->prepare("SELECT etat_livraison FROM livraisons WHERE id = ?");
    $av->execute([$idm]);
    $avant = $av->fetchColumn();
    $db->prepare("UPDATE livraisons SET nom = ?, prenom = ?, telephone = ?, wilaya = ?, commune = ?, adresse = ?, type_colis = ?, prix = ?, etat_livraison = IF(etat_livraison = 'Livré' OR ? IS NULL, etat_livraison, ?) WHERE id = ?")
       ->execute(array_merge($v, [$e, $e, $idm]));
    $av->execute([$idm]);
    $apres = $av->fetchColumn();
    if ($avant !== false && $apres !== false && $apres !== $avant) noter($db, $idm, $apres);
  }
}
if ($jetonOk && ($_POST["action"] ?? "") === "supprimer") {
  $db->prepare("DELETE FROM livraisons WHERE id = ?")->execute([(int) ($_POST["id"] ?? 0)]);
  $db->prepare("DELETE FROM suivi_etats WHERE livraison_id = ?")->execute([(int) ($_POST["id"] ?? 0)]);
}
$edit = null;
if (isset($_GET["modifier"])) {
  $q = $db->prepare("SELECT * FROM livraisons WHERE id = ?");
  $q->execute([(int) $_GET["modifier"]]);
  $edit = $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
if ($jetonOk && ($_POST["action"] ?? "") === "valider") {
  $st = $db->prepare("UPDATE livraisons SET etat_livraison = 'Livré' WHERE id = ? AND etat_livraison <> 'Livré'");
  $st->execute([(int) ($_POST["id"] ?? 0)]);
  if ($st->rowCount()) {
    noter($db, (int) $_POST["id"], "Livré");
    $msg = "Colis n° " . (int) $_POST["id"] . " : livraison validée (Livré).";
  }
}
if ($jetonOk && ($_POST["action"] ?? "") === "etat" && in_array($_POST["etat"] ?? "", ETATS, true)) {
  $st = $db->prepare("UPDATE livraisons SET etat_livraison = ? WHERE id = ? AND etat_livraison <> 'Livré'");
  $st->execute([$_POST["etat"], (int) ($_POST["id"] ?? 0)]);
  if ($st->rowCount()) {
    noter($db, (int) $_POST["id"], $_POST["etat"]);
    $msg = "Colis n° " . (int) $_POST["id"] . " : état changé en « " . $_POST["etat"] . " ».";
  }
}
if (isset($_GET["ticket"])) {
  $q = $db->prepare("SELECT * FROM livraisons WHERE id = ?");
  $q->execute([(int) $_GET["ticket"]]);
  if ($t = $q->fetch(PDO::FETCH_ASSOC)) {
    echo '<style>.ticket{width:340px;max-width:100%;margin:20px auto;border:2px dashed #000;padding:18px;font-family:system-ui;line-height:1.6}.ticket h2{margin:0;color:#1446e0}.ticket .n{font-size:1.4rem;font-weight:800;margin:6px 0}.ticket hr{border:0;border-top:1px solid #000;margin:10px 0}.ticket small{color:#555}.actions{text-align:center;margin:14px}.actions button{padding:10px 18px;background:#1446e0;color:#fff;border:0;border-radius:6px;font:inherit;cursor:pointer}@media print{.actions{display:none}.ticket{border-color:#000;margin:0}}</style>';
    echo '<div class="ticket"><img src="data:image/png;base64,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" alt="esay marketing" width="694" height="120" style="display:block;width:100%;max-width:280px;height:auto;margin-bottom:6px"><div>Ticket de livraison</div><div class="n">N° ' . str_pad((string) (int) $t["id"], 6, "0", STR_PAD_LEFT) . '</div><hr>'
       . '<div><b>Client :</b> ' . h($t["nom"] . " " . $t["prenom"]) . '</div>'
       . '<div><b>Téléphone :</b> ' . h($t["telephone"]) . '</div>'
       . '<div><b>Adresse :</b> ' . h($t["adresse"]) . '</div>'
       . '<div><b>Commune :</b> ' . h($t["commune"]) . '</div>'
       . '<div><b>Wilaya :</b> ' . h($t["wilaya"]) . '</div><hr>'
       . '<div><b>Type de colis :</b> ' . h($t["type_colis"] !== "" ? $t["type_colis"] : "—") . '</div>'
       . '<div><b>Prix :</b> ' . number_format((int) $t["prix"], 0, ",", " ") . ' DA</div>'
       . '<hr>'
       . '<small>Imprimé le ' . date("d/m/Y H:i") . '</small></div>'
       . '<div class="actions"><button type="button" onclick="telechargerPDF()">Télécharger PDF</button> <button type="button" onclick="window.print()">Imprimer</button> <a href="base.php?admin">Retour</a></div>'
       . '<script src="lib/html2canvas.min.js"></script><script src="lib/jspdf.umd.min.js"></script>'
       . '<script>async function telechargerPDF() {
  if (!window.html2canvas || !window.jspdf) { window.print(); return; }
  try {
    const canvas = await html2canvas(document.querySelector(".ticket"), { scale: 3, backgroundColor: "#ffffff" });
    const w = 90, h = w * canvas.height / canvas.width;
    const pdf = new window.jspdf.jsPDF({ unit: "mm", format: [w + 20, h + 20] });
    pdf.addImage(canvas.toDataURL("image/png"), "PNG", 10, 10, w, h);
    pdf.save("ticket-' . str_pad((string) (int) $t["id"], 6, "0", STR_PAD_LEFT) . '.pdf");
  } catch (e) { window.print(); }
}</script>';
    exit;
  }
}
$J = '<input type="hidden" name="jeton" value="' . h($_SESSION["jeton"]) . '">';
echo '<style>.f input,.f select,.f button{padding:10px;margin:0 6px 8px 0;font:inherit}.f button{background:#ff8a00;color:#000;font-weight:700;border:0;border-radius:6px;cursor:pointer}.f a{color:#c24e00}</style>';
echo '<form class="f" method="post" style="text-align:right">' . $J . '<input type="hidden" name="action" value="deconnexion"><button>Se déconnecter</button></form>';
if ($msg !== "") echo '<p style="background:#fff4e6;border:1px solid #ff8a00;padding:8px 12px;border-radius:6px">✔ ' . h($msg) . '</p>';
$filtre = in_array($_GET["etat"] ?? "", ETATS, true) ? $_GET["etat"] : "";
$cpt = $db->query("SELECT etat_livraison, COUNT(*) FROM livraisons GROUP BY etat_livraison")->fetchAll(PDO::FETCH_KEY_PAIR);
echo "<h1>États de livraison</h1><div><table><tr><th>État<th>Nombre de colis</tr>";
foreach (ETATS as $e) {
  echo '<tr><td><a href="base.php?admin&etat=' . urlencode($e) . '">' . ($e === $filtre ? "<b>" . h($e) . "</b>" : h($e)) . "</a><td>" . (int) ($cpt[$e] ?? 0);
}
echo '<tr><td><a href="base.php?admin">Tous</a><td>' . array_sum($cpt) . "</tr></table></div>";
$optC = "";
foreach ($db->query("SELECT id, nom, prenom, etat_livraison FROM livraisons WHERE etat_livraison <> 'Livré' ORDER BY id DESC LIMIT 300") as $c) {
  $optC .= '<option value="' . (int) $c["id"] . '">N° ' . (int) $c["id"] . " — " . h($c["nom"] . " " . $c["prenom"]) . " (" . h($c["etat_livraison"]) . ")</option>";
}
if ($optC !== "") {
  $optN = "";
  foreach (ETATS as $e) $optN .= "<option>" . h($e) . "</option>";
  echo '<form class="f" method="post" action="base.php?admin" style="margin:10px 0">' . $J . '<input type="hidden" name="action" value="etat">'
     . '<select name="id">' . $optC . '</select> <select name="etat">' . $optN . '</select><button>Changer l’état</button></form>';
}
$optT = '<option value="">Type de colis</option>';
foreach (TYPES as $t) $optT .= '<option' . ($edit && $edit["type_colis"] === $t ? ' selected' : '') . '>' . h($t) . '</option>';
$optE = "";
foreach (ETATS as $e) $optE .= "<option" . ($e === ($edit ? $edit["etat_livraison"] : ETATS[0]) ? " selected" : "") . ">" . h($e) . "</option>";
$val = fn($c) => $edit ? ' value="' . h($edit[$c]) . '"' : "";
echo '<h1>' . ($edit ? 'Modifier le client n° ' . (int) $edit["id"] : 'Livraisons') . '</h1><form class="f" method="post" action="base.php?admin">' . $J
   . '<input type="hidden" name="action" value="' . ($edit ? "modifier" : "ajouter") . '">'
   . ($edit ? '<input type="hidden" name="id" value="' . (int) $edit["id"] . '">' : "")
   . '<input name="nom" placeholder="Nom" required' . $val("nom") . '><input name="prenom" placeholder="Prénom" required' . $val("prenom") . '>'
   . '<input name="telephone" type="tel" placeholder="Téléphone" required' . $val("telephone") . '>'
   . '<select name="wilaya" id="w" required><option value="">Wilaya</option></select>'
   . '<select name="commune" id="c" required><option value="">Commune</option></select>'
   . '<input name="adresse" placeholder="Adresse" required' . $val("adresse") . '>'
   . '<select name="type_colis" required>' . $optT . '</select>'
   . '<input name="prix" type="number" min="0" step="1" placeholder="Prix (DA)" required' . $val("prix") . '>'
   . '<select name="etat" title="État de livraison"' . ($edit && $edit["etat_livraison"] === "Livré" ? " disabled" : "") . '>' . $optE . '</select>'
   . '<button>' . ($edit ? 'Enregistrer' : 'Ajouter') . '</button>'
   . ($edit ? ' <a href="base.php?admin">Annuler</a>' : "") . '</form>';
echo "<h1>" . ($filtre !== "" ? "Colis : " . h($filtre) : "Tous les colis") . "</h1>";
echo "<div><table><tr><th>N°<th>Nom<th>Prénom<th>Téléphone<th>Wilaya<th>Commune<th>Adresse<th>Type de colis<th>Prix<th>État de livraison<th>Actions</tr>";
$req = $db->prepare("SELECT * FROM livraisons" . ($filtre !== "" ? " WHERE etat_livraison = ?" : "") . " ORDER BY id DESC");
$req->execute($filtre !== "" ? [$filtre] : []);
$rows = $req->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $l) {
  echo "<tr>";
  foreach (["id", "nom", "prenom", "telephone", "wilaya", "commune", "adresse", "type_colis"] as $c) echo "<td>" . h($l[$c]);
  echo "<td>" . number_format((int) $l["prix"], 0, ",", " ") . " DA";
  if ($l["etat_livraison"] === "Livré") {
    echo "<td><b>Livré ✔</b>";
  } else {
    echo '<td><form class="f" method="post" style="margin:0">' . $J . '<input type="hidden" name="action" value="etat"><input type="hidden" name="id" value="' . (int) $l["id"] . '"><select name="etat" onchange="this.form.submit()">';
    foreach (ETATS as $e) echo "<option" . ($e === $l["etat_livraison"] ? " selected" : "") . ">" . h($e) . "</option>";
    echo "</select></form>";
  }
  $vb = in_array($l["etat_livraison"], ["Livré", "Annulé"], true) ? "" :
    '<form class="f" method="post" action="base.php?admin" style="display:inline" onsubmit="return confirm(\'Valider cette livraison ?\')">' . $J
    . '<input type="hidden" name="action" value="valider"><input type="hidden" name="id" value="' . (int) $l["id"] . '"><button>Valider la livraison</button></form> ';
  echo '<td>' . $vb . '<span class="f"><button type="button" onclick="suivi(' . (int) $l["id"] . ')">Suivi</button></span> <a href="base.php?admin&ticket=' . (int) $l["id"] . '">Ticket</a> <a href="base.php?admin&modifier=' . (int) $l["id"] . '">Modifier</a> '
     . '<form class="f" method="post" action="base.php?admin" style="display:inline" onsubmit="return confirm(\'Supprimer ce client ?\')">' . $J
     . '<input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="' . (int) $l["id"] . '"><button style="background:#b00020">Supprimer</button></form>';
}
echo "</table></div>";
$hist = [];
if ($rows) {
  $in = implode(",", array_map(fn($r) => (int) $r["id"], $rows));
  foreach ($db->query("SELECT livraison_id, etat, date_changement FROM suivi_etats WHERE livraison_id IN ($in) ORDER BY date_changement, id") as $hh) {
    $hist[(int) $hh["livraison_id"]][] = [$hh["etat"], date("d/m/Y H:i", strtotime($hh["date_changement"]))];
  }
}
$suivi = [];
foreach ($rows as $r) {
  $suivi[(int) $r["id"]] = ["client" => $r["nom"] . " " . $r["prenom"], "wilaya" => $r["wilaya"], "commune" => $r["commune"], "etat" => $r["etat_livraison"], "hist" => $hist[(int) $r["id"]] ?? []];
}
echo '<dialog id="suiviDlg" style="border:2px solid #ff8a00;border-radius:12px;padding:20px;max-width:440px;width:92%"><div id="suiviCorps"></div><form method="dialog" class="f" style="margin-top:14px"><button>Fermer</button></form></dialog>';
echo "<script>const SUIVI = " . json_encode((object) $suivi, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) . ';
const ETAPES = ["En préparation", "Expédié", "En livraison", "Livré"];
function suivi(id) {
  const d = SUIVI[id];
  if (!d) return;
  const box = document.getElementById("suiviCorps");
  box.textContent = "";
  const ajouter = (balise, texte, style) => {
    const e = document.createElement(balise);
    e.textContent = texte;
    if (style) e.style.cssText = style;
    box.appendChild(e);
    return e;
  };
  ajouter("h2", "Suivi du colis n° " + String(id).padStart(6, "0"), "color:#e65100;margin:0 0 6px");
  ajouter("p", d.client + " — " + d.commune + ", " + d.wilaya);
  const rang = ETAPES.indexOf(d.etat);
  const barre = document.createElement("div");
  barre.style.cssText = "display:flex;flex-wrap:wrap;gap:6px;margin:14px 0";
  ETAPES.forEach((nom, i) => {
    const sp = document.createElement("span");
    sp.textContent = (i <= rang ? "✔ " : "") + nom;
    sp.style.cssText = "padding:6px 10px;border-radius:14px;font-size:.9rem;" + (i <= rang ? "background:#ff8a00;color:#000;font-weight:700" : "background:#eee;color:#555");
    barre.appendChild(sp);
  });
  if (d.etat === "Annulé") {
    const sp = document.createElement("span");
    sp.textContent = "✖ Annulé";
    sp.style.cssText = "padding:6px 10px;border-radius:14px;font-size:.9rem;background:#b00020;color:#fff;font-weight:700";
    barre.appendChild(sp);
  }
  box.appendChild(barre);
  ajouter("h3", "Historique", "margin:10px 0 4px");
  if (!d.hist.length) ajouter("p", "Aucun historique enregistré pour ce colis. État actuel : " + d.etat + ".");
  d.hist.forEach((h) => ajouter("div", h[1] + " — " + h[0], "padding:4px 0;border-bottom:1px solid #f0b27a"));
  document.getElementById("suiviDlg").showModal();
}
</script>';
$WILAYAS = json_decode(<<<'JSON'
[{"c":1,"n":"Adrar","m":["Adrar","Akabli","Aoulef","Bouda","Fenoughil","In Zghmir","Ouled Ahmed Timmi","Reggane","Sali","Sebaa","Tamantit","Tamest","Timekten","Tit","Tsabit","Zaouiet Kounta"]},{"c":2,"n":"Chlef","m":["Abou El Hassane","Ain Merane","Benairia","Beni  Bouattab","Beni Haoua","Beni Rached","Boukadir","Bouzeghaia","Breira","Chettia","Chlef","Dahra","El Hadjadj","El Karimia","El Marsa","Harchoun","Herenfa","Labiod Medjadja","Moussadek","Oued Fodda","Oued Goussine","Oued Sly","Ouled Abbes","Ouled Ben Abdelkader","Ouled Fares","Oum Drou","Sendjas","Sidi Abderrahmane","Sidi Akkacha","Sobha","Tadjena","Talassa","Taougrit","Tenes","Zeboudja"]},{"c":3,"n":"Laghouat","m":["Ain Madhi","Benacer Benchohra","El Assafia","El Haouita","Hassi Delaa","Hassi R’Mel","Kheneg","Ksar El Hirane","Laghouat","Sidi Makhlouf","Tadjemout","Tadjrouna"]},{"c":4,"n":"Oum El Bouaghi","m":["Ain Babouche","Ain Beida","Ain Diss","Ain Fekroun","Ain Kercha","Ain M'lila","Ain Zitoun","Behir Chergui","Berriche","Bir Chouhada","Dhalaa","El Amiria","El Belala","El Djazia","El Fedjoudj Boughrara Sa","El Harmilia","Fkirina","Hanchir Toumghani","Ksar Sbahi","Meskiana","Oued Nini","Ouled Gacem","Ouled Hamla","Ouled Zouai","Oum El Bouaghi","Rahia","Sigus","Souk Naamane","Zorg"]},{"c":5,"n":"Batna","m":["Ain Djasser","Ain Touta","Ain Yagout","Arris","Batna","Beni Fedhala El Hakania","Boulhilat","Boumagueur","Boumia","Bouzina","Chemora","Chir","Djerma","El Hassi","Elmadher","Fesdis","Foum Toub","Ghassira","Gosbat","Guigba","Hidoussa","Ichmoul","Inoughissene","Kimmel","Ksar Belezma","Larbaa","Lazrou","Lemsane","Maafa","Menaa","Merouana","N’Gaous","Oued Chaaba","Oued El Ma","Oued Taga","Ouled Aouf","Ouled Fadel","Ouled Sellem","Ouled Si Slimane","Ouyoun El Assafir","Rahbat","Ras El Aioun","Sefiane","Seriana","Talkhamt","Taxlent","Tazoult","Teniet El Abed","Tighanimine","Tigherghar","Timgad","T’Kout","Zana El Beida"]},{"c":6,"n":"Béjaïa","m":["Adekar","Ait R'zine","Ait-Smail","Akbou","Akfadou","Amalou","Amizour","Aokas","Barbacha","Bejaia","Beni Djellil","Beni K'sila","Beni-Mallikeche","Benimaouche","Boudjellil","Bouhamza","Boukhelifa","Chellata","Chemini","Darguina","Dra El Caid","El Kseur","Fenaia Il Maten","Feraoun","Ighil-Ali","Ighram","Kendira","Kherrata","Leflaye","M'cisna","Melbou","Oued Ghir","Ouzellaguen","Seddouk","Sidi Ayad","Sidi-Aich","Smaoun","Souk El Tenine","Souk Oufella","Tala Hamza","Tamokra","Tamridjet","Taourit Ighil","Taskriout","Tazmalt","Tibane","Tichy","Tifra","Timezrit","Tinebdar","Tizi-N'berber","Toudja"]},{"c":7,"n":"Biskra","m":["Ain Naga","Biskra","Bordj Ben Azzouz","Bouchagroun","Chetma","El Feidh","El Ghrous","El Hadjeb","El Haouch","Foughala","Khangat Sidi Nadji","Lichana","Lioua","Mekhadma","Meziraa","M’Chouneche","M’Lili","Oumache","Ourlal","Sidi Okba","Tolga","Zeribet El Oued"]},{"c":8,"n":"Béchar","m":["Abadla","Bechar","Beni-Ounif","Boukais","Erg-Ferradj","Kenadsa","Lahmar","Machraa-Houari-Boumediene","Meridja","Mogheul","Tabelbala","Taghit"]},{"c":9,"n":"Blida","m":["Ain Romana","Beni Mered","Beni-Tamou","Benkhelil","Blida","Bouarfa","Boufarik","Bougara","Bouinan","Chebli","Chiffa","Chrea","Djebabra","El-Affroun","Guerrouaou","Hammam Elouane","Larbaa","Meftah","Mouzaia","Oued  Djer","Oued El Alleug","Ouled Slama","Ouled Yaich","Souhane","Soumaa"]},{"c":10,"n":"Bouira","m":["Aghbalou","Ahl El Ksar","Ain El Hadjar","Ain Laloui","Ain Turk","Ain-Bessem","Ait Laaziz","Aomar","Ath Mansour","Bechloul","Bir Ghbalou","Bordj Okhriss","Bouderbala","Bouira","Boukram","Chorfa","Dechmia","Dirah","Djebahia","El Adjiba","El Asnam","El Hachimia","El Khabouzia","El-Hakimia","El-Mokrani","Guerrouma","Hadjera Zerga","Haizer","Hanif","Kadiria","Lakhdaria","M Chedallah","Maala","Maamora","Mezdour","Oued El Berdi","Ouled Rached","Raouraoua","Ridane","Saharidj","Souk El Khemis","Sour El Ghozlane","Taghzout","Taguedite","Z'barbar (El Isseri )"]},{"c":11,"n":"Tamanrasset","m":["Abelsa","Ain Amguel","Idles","Tamanrasset","Tazrouk"]},{"c":12,"n":"Tébessa","m":["Ain Zerga","Bedjene","Bekkaria","Bir Dheheb","Bir Mokkadem","Boukhadra","Boulhaf Dyr","Cheria","El Aouinet","El Kouif","El Ma Labiod","El Meridj","El Mezeraa","El Ogla","Gourrigueur","Hammamet","Lahouidjbet","Morsott","Ouenza","Oum Ali","Safsaf El Ouesra","Stah Guentis","Tebessa","Thlidjene"]},{"c":13,"n":"Tlemcen","m":["Ain Fetah","Ain Fezza","Ain Ghoraba","Ain Kebira","Ain Nehala","Ain Tallout","Ain Youcef","Amieur","Azails","Bab El Assa","Beni Bahdel","Beni Boussaid","Beni Khellad","Beni Mester","Beni Ouarsous","Beni Semiel","Beni Snous","Bensekrane","Bouhlou","Chetouane","Dar Yaghmouracene","Djebala","El Fehoul","Fellaoucene","Ghazaouet","Hammam Boughrara","Hennaya","Honaine","Maghnia","Mansourah","Marsa Ben M’Hidi","Msirda Fouaga","Nedroma","Oued Lakhdar","Ouled Mimoun","Ouled Riyah","Remchi","Sabra","Sebaa Chioukh","Sebdou","Sidi Abdelli","Sidi Medjahed","Souahlia","Souani","Souk Thlata","Tianet","Tirni Beni Hediel","Tlemcen","Zenata"]},{"c":14,"n":"Tiaret","m":["Ain Bouchekif","Ain Deheb","Ain Dzarit","Ain El Hadid","Ain Kermes","Chehaima","Dahmouni","Djebilet Rosfa","Djileli Ben Amar","Faidja","Frenda","Guertoufa","Madna","Mahdia","Mechraa Sfa","Medrissa","Medroussa","Meghila","Mellakou","Nadorah","Naima","Oued Lili","Rahouia","Sebaine","Sebt","Sidi Abdelghani","Sidi Abderrahmane","Sidi Ali Mellal","Sidi Bakhti","Sidi Hosni","Sougueur","Tagdemt","Takhemaret","Tiaret","Tidda","Tousnina"]},{"c":15,"n":"Tizi Ouzou","m":["Abi-Youcef","Aghribs","Agouni-Gueghrane","Ain-El-Hammam","Ain-Zaouia","Ait Aggouacha","Ait Bouaddou","Ait Boumahdi","Ait Khellili","Ait Yahia Moussa","Ait-Aissa-Mimoun","Ait-Chafaa","Ait-Mahmoud","Ait-Oumalou","Ait-Toudert","Ait-Yahia","Akbil","Akerrou","Assi-Youcef","Azazga","Azeffoun","Beni Zmenzer","Beni-Aissi","Beni-Douala","Beni-Yenni","Beni-Zikki","Boghni","Boudjima","Bounouh","Bouzeguene","Draa-Ben-Khedda","Draa-El-Mizan","Freha","Frikat","Iboudrarene","Idjeur","Iferhounene","Ifigha","Iflissen","Illilten","Illoula Oumalou","Imsouhal","Irdjen","Larbaa Nath Irathen","M'kira","Maatkas","Makouda","Mechtras","Mekla","Mizrana","Ouacif","Ouadhias","Ouaguenoun","Sidi Namane","Souama","Souk-El-Tenine","Tadmait","Tigzirt","Timizart","Tirmitine","Tizi N'tleta","Tizi-Gheniff","Tizi-Ouzou","Tizi-Rached","Yakourene","Yatafene","Zekri"]},{"c":16,"n":"Alger","m":["Ain Benian","Ain Taya","Alger Centre","Bab El Oued","Bab Ezzouar","Baba Hassen","Bachedjerah","Baraki","Ben Aknoun","Beni Messous","Bir Mourad Rais","Bir Touta","Birkhadem","Bologhine Ibnou Ziri","Bordj El Bahri","Bordj El Kiffan","Bourouba","Bouzareah","Casbah","Cheraga","Dar El Beida","Dely Ibrahim","Djasr Kasentina","Douira","Draria","El Achour","El Biar","El Harrach","El Madania","El Magharia","El Marsa","El Mouradia","Hammamet","Herraoua","Hussein Dey","Hydra","Khraissia","Kouba","Les Eucalyptus","Maalma","Mohamed Belouzdad","Mohammadia","Oued Koriche","Oued Smar","Ouled Chebel","Ouled Fayet","Rahmania","Rais Hamidou","Reghaia","Rouiba","Sehaoula","Sidi M'hamed","Sidi Moussa","Souidania","Staoueli","Tessala El Merdja","Zeralda"]},{"c":17,"n":"Djelfa","m":["Ain Chouhada","Ain El Ibel","Ain Maabed","Ben Yaagoub","Charef","Dar Chioukh","Djelfa","Douis","El Gueddid","El Idrissia","Hassi Bahbah","Hassi El Euch","Moudjbara","M’Liliha","Sidi Baizid","Tadmit","Zaafrane","Zaccar"]},{"c":18,"n":"Jijel","m":["Bordj T'har","Boudria Beniyadjis","Bouraoui Belhadef","Boussif Ouled Askeur","Chahna","Chekfa","Djemaa Beni Habibi","Djimla","El Ancer","El Aouana","El Kennar Nouchfi","El Milia","Emir Abdelkader","Erraguene Souissi","Ghebala","Jijel","Kaous","Khiri Oued Adjoul","Oudjana","Ouled Rabah","Ouled Yahia Khadrouch","Selma Benziada","Settara","Sidi Abdelaziz","Sidi Marouf","Taher","Texenna","Ziama Mansouriah"]},{"c":19,"n":"Sétif","m":["Ain Abessa","Ain Arnat","Ain Azel","Ain El Kebira","Ain Lahdjar","Ain Oulmene","Ain-Legradj","Ain-Roua","Ain-Sebt","Ait Naoual Mezada","Ait-Tizi","Amoucha","Babor","Bazer-Sakra","Beidha Bordj","Bellaa","Beni Chebana","Beni Fouda","Beni Ourtilane","Beni Oussine","Beni-Aziz","Beni-Mouhli","Bir Haddada","Bir-El-Arch","Bouandas","Bougaa","Bousselam","Boutaleb","Dehamcha","Djemila","Draa-Kebila","El Eulma","El Ouricia","El-Ouldja","Guellal","Guelta Zerka","Guenzet","Guidjel","Hamam Soukhna","Hamma","Hammam Guergour","Harbil","Kasr El Abtal","Maaouia","Maouaklane","Mezloug","Oued El Bared","Ouled Addouane","Ouled Sabor","Ouled Si Ahmed","Ouled Tebben","Rosfa","Salah Bey","Serdj-El-Ghoul","Setif","Tachouda","Tala-Ifacene","Taya","Tella","Tizi N'bechar"]},{"c":20,"n":"Saïda","m":["Ain El Hadjar","Ain Sekhouna","Ain Soltane","Doui Thabet","El Hassasna","Hounet","Maamora","Moulay Larbi","Ouled Brahim","Ouled Khaled","Saida","Sidi Ahmed","Sidi Amar","Sidi Boubekeur","Tircine","Youb"]},{"c":21,"n":"Skikda","m":["Ain Bouziane","Ain Charchar","Ain Kechra","Ain Zouit","Azzaba","Bekkouche Lakhdar","Ben Azzouz","Beni Bechir","Beni Oulbane","Beni Zid","Bin El Ouiden","Bouchetata","Cheraia","Collo","Djendel Saadi Mohamed","El Arrouch","El Ghedir","El Hadaiek","El Marsa","Emjez Edchich","Es Sebt","Filfila","Hammadi Krouma","Kanoua","Kerkara","Khenag Maoune","Oued Zhour","Ouldja Boulbalout","Ouled Attia","Ouled Habbaba","Oum Toub","Ramdane Djamel","Salah Bouchaour","Sidi Mezghiche","Skikda","Tamalous","Zerdezas","Zitouna"]},{"c":22,"n":"Sidi Bel Abbès","m":["Ain El Berd","Ain Kada","Ain Thrid","Ain Tindamine","Ain- Adden","Amarnas","Bedrabine El Mokrani","Belarbi","Ben Badis","Benachiba Chelia","Bir El Hammam","Boudjebaa El Bordj","Boukhanefis","Chetouane Belaila","Dhaya","El Hacaiba","Hassi Dahou","Hassi Zahana","Lamtar","M'cid","Makedra","Marhoum","Merine","Mezaourou","Mostefa  Ben Brahim","Moulay Slissen","Oued Sebaa","Oued Sefioun","Oued Taourira","Ras El Ma","Redjem Demouche","Sehala Thaoura","Sfisef","Sidi Ali Benyoub","Sidi Ali Boussidi","Sidi Bel-Abbes","Sidi Brahim","Sidi Chaib","Sidi Dahou Zairs","Sidi Hamadouche","Sidi Khaled","Sidi Lahcene","Sidi Yacoub","Tabia","Taoudmout","Tefessour","Teghalimet","Telagh","Tenira","Tessala","Tilmouni","Zerouala"]},{"c":23,"n":"Annaba","m":["Ain El Berda","Annaba","Berrahal","Chetaibi","Cheurfa","El Bouni","El Eulma","El Hadjar","Oued El Aneb","Seraidi","Sidi Amar","Treat"]},{"c":24,"n":"Guelma","m":["Ain Ben Beida","Ain Larbi","Ain Makhlouf","Ain Regada","Ain Sandel","Belkheir","Bendjarah","Beni Mezline","Bordj Sabath","Bou Hachana","Bou Hamdane","Bouati Mahmoud","Bouchegouf","Boumahra Ahmed","Dahouara","Djeballah Khemissi","El Fedjoudj","Guelaat Bou Sbaa","Guelma","Hammam Debagh","Hammam N'bail","Heliopolis","Houari Boumedienne","Khezaras","Medjez Amar","Medjez Sfa","Nechmaya","Oued Cheham","Oued Ferragha","Oued Zenati","Ras El Agba","Roknia","Sellaoua Announa","Tamlouka"]},{"c":25,"n":"Constantine","m":["Ain Abid","Ain Smara","Ben Badis","Beni Hamidane","Constantine","Didouche Mourad","El Khroub","Hamma Bouziane","Ibn Ziad","Messaoud Boudjeriou","Ouled Rahmoun","Zighoud Youcef"]},{"c":26,"n":"Médéa","m":["Aissaouia","Al Azizia","Baata","Benchicao","Beni Slimane","Berrouaghia","Bir Ben Abed","Bouaichoune","Bouchrahil","Bouskene","Deux Bassins","Djouab","Draa Essamar","Eddouair","El Guelb El Kebir","El Hamdania","El Omaria","Hannacha","Khamsa Djoumaa","Medea","Medjebar","Meghraoua","Mezghenna","Mihoub","Ouamri","Oued Harbil","Ouled Bouachra","Ouled Brahim","Ouled Deide","Ouzera","Rebaia","Sedraia","Seghouane","Si Mahdjoub","Sidi Errabie","Sidi Naamane","Sidi Zahar","Sidi Ziane","Souagui","Tablat","Tamezguida","Tizi Mahdi","Zoubiria"]},{"c":27,"n":"Mostaganem","m":["Achaacha","Ain-Boudinar","Ain-Nouissy","Ain-Sidi Cherif","Ain-Tedles","Benabdelmalek Ramdane","Bouguirat","Fornaka","Hadjadj","Hassi Mameche","Hassiane","Khadra","Kheir-Eddine","Mansourah","Mazagran","Mesra","Mostaganem","Nekmaria","Oued El Kheir","Ouled Boughalem","Ouled-Maalah","Safsaf","Sayada","Sidi Ali","Sidi Belaattar","Sidi-Lakhdar","Sirat","Souaflia","Sour","Stidia","Tazgait","Touahria"]},{"c":28,"n":"M'Sila","m":["Ain El Hadjel","Ain Khadra","Belaiba","Beni Ilmane","Berhoum","Bouti Sayah","Chellal","Dehahna","Hammam Dhalaa","Khetouti Sed El Djir","Maadid","Maarif","Magra","M’Sila","M’Tarfa","Ouanougha","Ouled Addi Guebala","Ouled Derradj","Ouled Madhi","Ouled Mansour","Sidi Aissa","Sidi Hadjeres","Souamaa","Tarmount"]},{"c":29,"n":"Mascara","m":["Ain Fares","Ain Fekan","Ain Ferah","Ain Frass","Alaimia","Aouf","Benian","Bou Henni","Bouhanifia","Chorfa","El Bordj","El Gaada","El Ghomri","El Gueitena","El Hachem","El Keurt","El Mamounia","El Menaouer","Ferraguig","Froha","Gharrous","Ghriss","Guerdjoum","Hacine","Khalouia","Makhda","Maoussa","Mascara","Matemore","Mocta-Douz","Mohammadia","Nesmot","Oggaz","Oued El Abtal","Oued Taria","Ras El Ain Amirouche","Sedjerara","Sehailia","Sidi Abdeldjebar","Sidi Abdelmoumene","Sidi Boussaid","Sidi Kada","Sig","Tighennif","Tizi","Zahana","Zelamta"]},{"c":30,"n":"Ouargla","m":["Ain Beida","El Borma","Hassi Ben Abdellah","Hassi Messaoud","N'goussa","Ouargla","Rouissat","Sidi Khouiled"]},{"c":31,"n":"Oran","m":["Ain Biya","Ain Kerma","Ain Turk","Arzew","Ben Freha","Bethioua","Bir El Djir","Boufatis","Bousfer","Boutlelis","El Ancor","El Braya","El Kerma","Es Senia","Gdyel","Hassi Ben Okba","Hassi Bounif","Hassi Mefsoukh","Marsat El Hadjadj","Mers El Kebir","Messerghin","Oran","Oued Tlelat","Sidi Ben Yebka","Sidi Chami","Tafraoui"]},{"c":32,"n":"El Bayadh","m":["Boualem","Bougtob","Brezina","Cheguig","El Bayadh","El Kheither","Ghassoul","Kef El Ahmar","Krakda","Rogassa","Sidi Amar","Sidi Slimane","Sidi Tifour","Stitten","Tousmouline"]},{"c":33,"n":"Illizi","m":["Bordj Omar Driss","Debdeb","Illizi","In Amenas"]},{"c":34,"n":"Bordj Bou Arreridj","m":["Ain Taghrout","Ain Tesra","B. B. Arreridj","Belimour","Ben Daoud","Bir Kasdali","Bordj Ghedir","Bordj Zemmoura","Colla","Djaafra","El Achir","El Annasseur","El Euch","El M'hir","El Main","Elhammadia","Ghailasa","Haraza","Hasnaoua","Khelil","Ksour","Mansoura","Medjana","Ouled Brahem","Ouled Dahmane","Ouled Sidi-Brahim","Rabta","Ras El Oued","Sidi-Embarek","Taglait","Tassamert","Tefreg","Teniet En Nasr","Tixter"]},{"c":35,"n":"Boumerdès","m":["Afir","Ammal","Baghlia","Ben Choud","Beni Amrane","Bordj Menaiel","Boudouaou","Boudouaou El Bahri","Boumerdes","Bouzegza Keddara","Chabet El Ameur","Corso","Dellys","Djinet","El Kharrouba","Hammedi","Isser","Khemis El Khechna","Larbatache","Leghata","Naciria","Ouled Aissa","Ouled Hedadj","Ouled Moussa","Si Mustapha","Sidi Daoud","Souk El Had","Taourga","Thenia","Tidjelabine","Timezrit","Zemmouri"]},{"c":36,"n":"El Tarf","m":["Ain El Assel","Ain Kerma","Asfour","Ben M Hidi","Berrihane","Besbes","Bougous","Bouhadjar","Bouteldja","Chebaita Mokhtar","Chefia","Chihani","Drean","Echatt","El Aioun","El Kala","El Tarf","Hammam Beni Salah","Lac Des Oiseaux","Oued Zitoun","Raml Souk","Souarekh","Zerizer","Zitouna"]},{"c":37,"n":"Tindouf","m":["Oum El Assel","Tindouf"]},{"c":38,"n":"Tissemsilt","m":["Ammari","Beni Chaib","Beni Lahcene","Bordj Bounaama","Bordj El Emir Abdelkader","Boucaid","Khemisti","Larbaa","Lardjem","Layoune","Lazharia","Maacem","Melaab","Ouled Bessam","Sidi Abed","Sidi Boutouchent","Sidi Lantri","Sidi Slimane","Tamellahet","Theniet El Had","Tissemsilt","Youssoufia"]},{"c":39,"n":"El Oued","m":["Bayadha","Ben Guecha","Debila","Douar El Maa","El Ogla","El-Oued","Guemar","Hamraia","Hassani Abdelkrim","Hassi Khalifa","Kouinine","Magrane","Mih Ouansa","Nakhla","Oued El Alenda","Ourmes","Reguiba","Robbah","Sidi Aoun","Taghzout","Taleb Larbi","Trifaoui"]},{"c":40,"n":"Khenchela","m":["Ain Touila","Babar","Baghai","Bouhmama","Chechar","Chelia","Djellal","El Hamma","El Mahmal","El Oueldja","Ensigha","Kais","Khenchela","Khirane","M'sara","M'toussa","Ouled Rechache","Remila","Tamza","Taouzianat","Yabous"]},{"c":41,"n":"Souk Ahras","m":["Ain Soltane","Ain Zana","Bir Bouhouche","Drea","Haddada","Hanencha","Khedara","Khemissa","M'daourouche","Machroha","Merahna","Oued Kebrit","Ouillen","Ouled Driss","Ouled Moumen","Oum El Adhaim","Ragouba","Safel El Ouiden","Sedrata","Sidi Fredj","Souk Ahras","Taoura","Terraguelt","Tiffech","Zaarouria","Zouabi"]},{"c":42,"n":"Tipaza","m":["Aghbal","Ahmer El Ain","Ain Tagourait","Attatba","Beni Mileuk","Bou Haroun","Bou Ismail","Bourkika","Chaiba","Cherchell","Damous","Douaouda","Fouka","Gouraya","Hadjout","Hadjret Ennous","Khemisti","Kolea","Larhat","Menaceur","Merad","Messelmoun","Nador","Sidi Ghiles","Sidi Rached","Sidi Semiane","Sidi-Amar","Tipaza"]},{"c":43,"n":"Mila","m":["Ahmed Rachedi","Ain Beida Harriche","Ain Mellouk","Ain Tine","Amira Arres","Benyahia Abderrahmane","Bouhatem","Chelghoum Laid","Chigara","Derrahi Bousselah","El Ayadi Barbes","El Mechira","Ferdjioua","Grarem Gouga","Hamala","Mila","Minar Zarza","Oued Athmenia","Oued Endja","Oued Seguen","Ouled Khalouf","Rouached","Sidi Khelifa","Sidi Merouane","Tadjenanet","Tassadane Haddada","Tassala Lematai","Teleghma","Terrai Bainen","Tiberguent","Yahia Beniguecha","Zeghaia"]},{"c":44,"n":"Aïn Defla","m":["Ain-Benian","Ain-Bouyahia","Ain-Defla","Ain-Lechiakh","Ain-Soltane","Ain-Torki","Arib","Bathia","Belaas","Ben Allal","Bir-Ould-Khelifa","Birbouche","Bordj-Emir-Khaled","Boumedfaa","Bourached","Djelida","Djemaa Ouled Cheikh","Djendel","El-Abadia","El-Amra","El-Attaf","El-Maine","Hammam-Righa","Hassania","Hoceinia","Khemis-Miliana","Mekhatria","Miliana","Oued Chorfa","Oued Djemaa","Rouina","Sidi-Lakhdar","Tacheta Zegagha","Tarik-Ibn-Ziad","Tiberkanine","Zeddine"]},{"c":45,"n":"Naâma","m":["Ain Ben Khelil","Ain Sefra","Asla","Djenienne Bourezg","El Biodh","Kasdir","Makmen Ben Amar","Mecheria","Moghrar","Naama","Sfissifa","Tiout"]},{"c":46,"n":"Aïn Témouchent","m":["Aghlal","Ain El Arbaa","Ain Kihal","Ain Temouchent","Ain Tolba","Aoubellil","Beni Saf","Bouzedjar","Chaabat El Ham","Chentouf","El Amria","El Maleh","El Messaid","Emir Abdelkader","Hammam Bou Hadjar","Hassasna","Hassi El Ghella","Oued Berkeche","Oued Sebbah","Ouled Boudjemaa","Ouled Kihal","Oulhaca El Gheraba","Sidi Ben Adda","Sidi Boumediene","Sidi Ouriache","Sidi Safi","Tamzoura","Terga"]},{"c":47,"n":"Ghardaïa","m":["Berriane","Bounoura","Dhayet Bendhahoua","El Atteuf","El Guerrara","Ghardaia","Mansoura","Metlili","Sebseb","Zelfana"]},{"c":48,"n":"Relizane","m":["Ain Rahma","Ain-Tarek","Ammi Moussa","Belaassel Bouzagza","Bendaoud","Beni Dergoun","Beni Zentis","Dar Ben Abdelah","Djidiouia","El H'madna","El Hassi","El Ouldja","El-Guettar","El-Matmar","Had Echkalla","Hamri","Kalaa","Lahlef","Mazouna","Mediouna","Mendes","Merdja Sidi Abed","Ouarizane","Oued El Djemaa","Oued Essalem","Oued-Rhiou","Ouled Aiche","Ouled Sidi Mihoub","Ramka","Relizane","Sidi Khettab","Sidi Lazreg","Sidi M'hamed Benali","Sidi M'hamed Benaouda","Sidi Saada","Souk El Had","Yellel","Zemmoura"]},{"c":49,"n":"Timimoun","m":["Aougrout","Charouine","Deldoul","Ksar Kaddour","Metarfa","Ouled Aissa","Ouled Said","Talmine","Timimoun","Tinerkouk"]},{"c":50,"n":"Bordj Badji Mokhtar","m":["Bordj Badji Mokhtar","Timiaouine"]},{"c":51,"n":"Ouled Djellal","m":["Besbes","Chaiba","Doucen","Ouled Djellal","Ras El Miad","Sidi Khaled"]},{"c":52,"n":"Béni Abbès","m":["Beni-Abbes","Beni-Ikhlef","El Ouata","Igli","Kerzaz","Ksabi","Ouled-Khodeir","Tamtert","Timoudi"]},{"c":53,"n":"In Salah","m":["Ain Salah","Foggaret Ezzoua","Inghar"]},{"c":54,"n":"In Guezzam","m":["Ain Guezzam","Tin Zouatine"]},{"c":55,"n":"Touggourt","m":["Benaceur","Blidet Amor","El Alia","El-Hadjira","M'naguer","Megarine","Nezla","Sidi Slimane","Taibet","Tebesbest","Temacine","Touggourt","Zaouia El Abidia"]},{"c":56,"n":"Djanet","m":["Bordj El Haouass","Djanet"]},{"c":57,"n":"El M'Ghair","m":["Djamaa","El-M'ghaier","M'rara","Oum Touyour","Sidi Amrane","Sidi Khelil","Still","Tenedla"]},{"c":58,"n":"El Meniaa","m":["El Meniaa","Hassi Fehal","Hassi Gara"]},{"c":59,"n":"Aflou","m":["Aflou","Ain Sidi Ali","Brida","El Beidha","El Ghicha","Gueltat Sidi Saad","Hadj Mechri","Oued M'Zi","Oued Morra","Sebgag","Sidi Bouzid","Taouiala"]},{"c":60,"n":"Barika","m":["Abdelkader Azil","Barika","Bitam","Djezzar","M’Doukal","Ouled Ammar","Seggana","Tilatou"]},{"c":61,"n":"El Kantara","m":["Ain Zaatout","Branis","Djemourah","El Kantara","El Outaya"]},{"c":62,"n":"Bir El Ater","m":["Bir El Ater","El Ogla El Melha","Ferkane","Negrine"]},{"c":63,"n":"El Aricha","m":["El Aricha","El Bouihi","El Gor","Sidi Djillali"]},{"c":64,"n":"Ksar Chellala","m":["Bougara","Hamadia","Ksar Chellala","Rechaiga","Serguine","Zmalet El Emir Abdelkader"]},{"c":65,"n":"Aïn Ouessara","m":["Ain Fekka","Ain Ouessara","Benhar","Birine","Bouira Lahdab","El Khemis","Guernini","Had Sahary","Hassi Fedoul","Sidi Ladjel"]},{"c":66,"n":"Messaad","m":["Amourah","Deldoul","Faidh El Botma","Guettara","Messaad","Oum Laadham","Sed Rahal","Selmana"]},{"c":67,"n":"Ksar El Boukhari","m":["Ain Boucif","Ain Ouksir","Aziz","Boghar","Bouaiche","Boughezoul","Chahbounia","Chelalet El Adhaoura","Cheniguel","Derrag","El Ouinet","Kef Lakhdar","Ksar El Boukhari","M’Fatha","Ouled Antar","Ouled Hellal","Ouled Maaref","Oum El Djallil","Saneg","Sidi Damed","Tafraout"]},{"c":68,"n":"Bou Saâda","m":["Ain El Meleh","Ain Errich","Ain Fares","Ben Srour","Benzouh","Bir Foda","Bou Saada","Djebel Messaad","El Hamel","El Houamed","Khoubana","Medjedel","Menaa","Mouhamed Boudiaf","M’Cif","Ouled Sidi Brahim","Ouled Slimane","Oultem","Sidi Ameur","Sidi M’Hamed","Slim","Tamsa","Zarzour"]},{"c":69,"n":"El Abiodh Sidi Cheikh","m":["Ain El Orak","Arbaouat","Boussemghoun","Chellala","El Abiodh Sidi Cheikh","El Bnoud","El Meharra"]}]
JSON, true);
echo "<script>const W = " . json_encode($WILAYAS, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) . ';
const w = document.getElementById("w"), c = document.getElementById("c");
W.forEach((x) => w.add(new Option(String(x.c).padStart(2, "0") + " - " + x.n, x.n)));
w.addEventListener("change", () => {
  c.length = 1;
  const x = W.find((y) => y.n === w.value);
  (x ? x.m : []).forEach((n) => c.add(new Option(n, n)));
});
const E = ' . json_encode($edit ? ["w" => $edit["wilaya"], "c" => $edit["commune"]] : null, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) . ';
if (E) { w.value = E.w; w.dispatchEvent(new Event("change")); c.value = E.c; }</script>';
