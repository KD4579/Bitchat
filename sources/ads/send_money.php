<?php 
if ($wo['loggedin'] == false || $wo['config']['user_ads'] == 0) {
  header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
  exit();

}


$wo['description'] = $wo['config']['siteDesc'];
$wo['keywords']    = $wo['config']['siteKeywords'];
$wo['page']        = 'ads';
$wo['ap']          = 'send';
$wo['title']       = $wo['lang']['send_money'];
$wo['ads']         = Wo_GetMyAds();
$wo['content']     = Wo_LoadPage('ads/send_money');
// BC: the page is only a pop-up: open it, and go on to the wallet page when it is closed
$wo['content']    .= '<script>$(function () { $("#send_money_modal").modal("show").on("hidden.bs.modal", function () { window.location.href = "' . $wo['config']['site_url'] . '/wallet"; }); });</script>';


?>