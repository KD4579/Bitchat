<?php
if ($wo['config']['forum_visibility'] == 1) {
	if ($wo['loggedin'] == false) {
	  header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
	  exit();
	}
}
if ($wo['config']['forum'] == 0) {
	header("Location: " . $wo['config']['site_url']);
    exit();
}
// BC: this theme has no forum events page, show the forum instead of an error
if (!file_exists('themes/' . $wo['config']['theme'] . '/layout/forum/events.phtml')) {
	header("Location: " . $wo['config']['site_url'] . '/forum');
	exit();
}
$wo['description'] = $wo['config']['siteDesc'];
$wo['keywords']    = $wo['config']['siteKeywords'];
$wo['page']        = 'forum';
$wo['active']      = 'events';
$wo['title']       = $wo['config']['siteTitle'];
$wo['content']     = Wo_LoadPage('forum/events');