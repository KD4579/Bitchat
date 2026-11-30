<?php
if ($wo['config']['blogs'] == 0) {
    header("Location: " . $wo['config']['site_url']);
    exit();
}
if (empty($_GET['id'])) {
    header("Location: " . $wo['config']['site_url']);
    exit();
}

$_GET['id'] = str_replace("/", "", $_GET['id']);
$_GET['id'] = Wo_GetBlogIdFromUrl($_GET['id']);
if (empty($_GET['id']) || !is_numeric($_GET['id'])) {
    include __DIR__ . '/404.php';
    return;
}
$article = Wo_GetArticle($_GET['id']);
$id      = Wo_Secure($_GET['id']);
if (empty($article)) {
    include __DIR__ . '/404.php';
    return;
}
$sql_query         = mysqli_query($sqlConnect, "UPDATE `Wo_Blog` SET `view` = `view` + 1 WHERE `id` = '$id'");
$wo['description'] = $article['description'];
$wo['keywords']    = $article['tags'];
$wo['page']        = 'read-blog';
$wo['article']     = $article;
$wo['author']      = $article['author'];
$wo['title']       = $article['title'];
$wo['content']     = Wo_LoadPage('blog/read-blog');
