<?php
/**
 * Title: 文章头（眉题 / 标题 / 署名行 + 复制 MD + 点赞分享）
 * Slug: paddysun-newsprint/article-header
 * Categories: paddysun-newsprint
 * Block Types: core/post-title
 * Description: Typora Newsprint 文章头：分类眉题、底线标题，署名行（日期 · 作者 · 阅读时间）右侧工具组带「复制 MD」小按钮与点赞/分享图标按钮（v1.3.0）；署名行下方为特色题图（无图自动不输出，0.10.4 站长反馈补）。
 *
 * S2 P3-3 渐进增强：按钮块挂 np-copymd-boot（className 走合法块属性，两面校验安全）。
 * style.css 默认 display:none，copy-md.js 就绪后补 np-copymd--on 现身；无 JS 时
 * 按钮不出现，href="#" 死链不可点。不直接给 <a> 加 hidden——不在 core/button
 * 区块校验白名单，站点编辑器会判 invalid（历史坑：裸标记过不了校验）。
 *
 * @package Paddysun_Newsprint
 */

?>
<!-- wp:group {"tagName":"header","className":"np-article__header","layout":{"type":"default"}} -->
<header class="wp-block-group np-article__header">
	<!-- wp:post-terms {"term":"category","className":"np-article__kicker np-first-term"} /-->

	<!-- wp:post-title {"level":1,"className":"np-article__title"} /-->

	<!-- wp:group {"className":"np-article__byline","layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"center"}} -->
	<div class="wp-block-group np-article__byline">
		<!-- wp:group {"className":"np-article__meta","layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"center"}} -->
		<div class="wp-block-group np-article__meta">
			<?php
			// 末尾补 \n：PHP 会吞掉关闭标记后的首个换行，缺它则输出比静态版少一节换行。
			// 同串亦用于 date_i18n，译文只需给一条 PHP 日期格式（如 Y年n月j日 → F j, Y）。
			/* translators: PHP 日期格式串。 */
			echo '<!-- wp:post-date {"format":"' . esc_attr( __( 'Y年n月j日', 'paddysun-newsprint' ) ) . '"} /-->' . "\n";
			?>
			<!-- wp:post-author-name /-->
			<!-- wp:post-time-to-read {"averageReadingSpeed":400} /-->
		</div>
		<!-- /wp:group -->

		<!-- wp:group {"className":"np-article__tools","layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"center"}} -->
		<div class="wp-block-group np-article__tools">
			<!-- wp:buttons {"className":"np-copymd-wrap np-copymd-boot"} -->
			<div class="wp-block-buttons np-copymd-wrap np-copymd-boot">
				<!-- wp:button {"className":"np-copymd"} -->
				<div class="wp-block-button np-copymd"><a class="wp-block-button__link wp-element-button" href="#"><?php esc_html_e( '复制 MD', 'paddysun-newsprint' ); ?></a></div>
				<!-- /wp:button -->
			</div>
			<!-- /wp:buttons -->

			<!-- wp:html -->
			<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme-generated HTML. */ echo paddysun_ns_engage_buttons( 'byline' ); ?>
			<!-- /wp:html -->
		</div>
		<!-- /wp:group -->
	</div>
	<!-- /wp:group -->

	<!-- wp:post-featured-image {"sizeSlug":"large","className":"np-article__image"} /-->
</header>
<!-- /wp:group -->
