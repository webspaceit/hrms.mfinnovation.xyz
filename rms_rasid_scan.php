<?php
$pdo = new PDO("mysql:host=localhost;dbname=oop_rms;charset=utf8mb4","root","");
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$hits = [];
foreach ($tables as $t) {
  $cols = $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_ASSOC);
  foreach ($cols as $c) {
    if (stripos($c['Type'],'char')===false && stripos($c['Type'],'text')===false) continue;
    $st = $pdo->prepare("SELECT COUNT(*) FROM `$t` WHERE `{$c['Field']}` LIKE ?");
    $st->execute(['%রসিদ%']);
    $n = (int)$st->fetchColumn();
    if ($n>0) $hits[] = "$t.{$c['Field']}=$n";
  }
}
echo $hits ? implode(PHP_EOL,$hits) : "no db hits";