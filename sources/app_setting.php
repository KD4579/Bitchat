<?php
// Old WoWonder address with no page behind it in any theme (it crashed). App settings live on each app's own page.
if ($wo['loggedin'] == false) {
  header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
  exit();
}
header("Location: " . Wo_SeoLink('index.php?link1=apps'));
exit();
