<?php
/**
 * Title: 文章悬浮快捷栏
 * Slug: paddysun-newsprint/article-rail
 * Categories: paddysun-newsprint
 * Description: 文章页右下悬浮快捷栏（≥1400px 显示）：回到主页 / 随机换一篇 / 去读者来信 / 点赞 / 分享 / 回到顶部（滚深现身、常驻占位不推移他钮；视口贴边与右侧目录/广告天然错位）。服务端渲染自 inc/engagement.php §3，np-engage-boot 渐进增强（无 JS 整体不输出）。注意：快捷栏 markup 必须经 .php pattern 输出——.html 模板内的 PHP 不执行。
 *
 * @package Paddysun_Newsprint
 */

?>
<!-- wp:group {"className":"np-rail-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group np-rail-wrap">
	<!-- wp:html -->
	<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme-generated HTML. */ echo paddysun_ns_engage_rail(); ?>
	<!-- /wp:html -->
</div>
<!-- /wp:group -->
