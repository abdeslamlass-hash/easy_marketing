<?php
// Fichier de test : il affiche ce que contient base.php (jamais le mot de passe lui-même). Supprimez-le après usage.
$trouve = false;
foreach (file(__DIR__ . "/base.php") as $l) {
  if (preg_match('/^const EMAIL_ADMIN = "(.*)";/', $l, $m)) {
    $trouve = true;
    echo "E-mail enregistré : [" . htmlspecialchars($m[1]) . "]<br>";
  }
  if (preg_match('/^const MOT_DE_PASSE = "(.*)";/', $l, $m)) {
    echo "Mot de passe enregistré : " . strlen($m[1]) . " caractères"
       . ($m[1] !== trim($m[1]) ? " (ATTENTION : espace au début ou à la fin)" : "") . "<br>";
  }
}
if (!$trouve) echo "Ligne EMAIL_ADMIN introuvable : le fichier base.php n’est pas la bonne version.";
echo "<br>Dernière modification de base.php : " . date("d/m/Y H:i:s", filemtime(__DIR__ . "/base.php"));
