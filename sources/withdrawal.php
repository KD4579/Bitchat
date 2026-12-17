<?php 
if ($wo['loggedin'] == false) {
    header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
    exit();
}
if ($wo['config']['affiliate_system'] != 1 && $wo['config']['point_allow_withdrawal'] != 1 && $wo['config']['funding_system'] != 1 && $wo['config']['store_system'] != 'on') {
	header("Location: " . $wo['config']['site_url']);
    exit();
}
// BC 2026-12-18: all earnings now live in the TRDC wallet and withdrawals are TRDC only,
// so the old cash withdrawal page sends people to the wallet's TRDC withdrawal section.
header("Location: " . Wo_SeoLink('index.php?link1=wallet') . '#trdc-withdraw');
exit();
$wo['description'] = $wo['config']['siteDesc'];
$wo['keywords']    = $wo['config']['siteKeywords'];
$wo['page']        = 'withdrawal';
$wo['title']       = $wo['lang']['withdrawal'];
$wo['content']     = Wo_LoadPage('withdrawal/content');