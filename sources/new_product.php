<?php
if ($wo['loggedin'] == false) {
    header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
    exit();
}
if ($wo['config']['classified'] == 0) {
    header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
    exit();
}
$wo['description'] = $wo['config']['siteDesc'];
$wo['keywords']    = $wo['config']['siteKeywords'];
$wo['page']        = 'create_product';
$wo['title']       = $wo['lang']['sell_new_product'];
$wo['content']     = Wo_LoadPage('products/create');
// BC: the page is only a pop-up: open it, and go on to the my products page when it is closed
$wo['content']    .= '<script>$(function () { $("#create-product-modal").modal("show").on("hidden.bs.modal", function () { window.location.href = "' . $wo['config']['site_url'] . '/my-products"; }); });</script>';

