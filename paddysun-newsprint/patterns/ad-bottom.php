<?php
/**
 * Title: 广告位 · 文章页读者来信上方
 * Slug: paddysun-newsprint/ad-bottom
 * Categories: paddysun-newsprint
 * Description: 三端均输出在「读者来信」上方，宽度一律与文章尾双规线一致（正文栏自适应）；可分端开关与独立跳转链接。出厂占位，后台填码后输出受信代码。
 *
 * @package Paddysun_Newsprint
 */

?>
<!-- wp:html -->
<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized trusted admin HTML. */ echo paddysun_ns_ad_slot( 'article_bottom' ); ?>
<!-- /wp:html -->
