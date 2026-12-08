<?php
/**
 * Title: 同版文章（评论区后）
 * Slug: paddysun-newsprint/article-related
 * Categories: paddysun-newsprint
 * Description: 评论区之后的「同版文章」：当前文章首个分类的最近 3 篇（排除自身、置顶不优先），/blog 年历清单样式（np-blogyear__list：编号 + 标题 + 日期，规线分隔）。自跑 WP_Query 直出 wp:html（blog-archive 同款做法）；当前文章无分类或无可选文章时整块不输出。
 *
 * @package Paddysun_Newsprint
 */

?>
<!-- wp:html -->
<?php
$paddysun_related_id   = get_the_ID();
$paddysun_related_cats = $paddysun_related_id ? wp_get_post_categories( $paddysun_related_id ) : array();
if ( $paddysun_related_cats && ! post_password_required( $paddysun_related_id ) ) :
	$paddysun_related_q = new WP_Query(
		array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'has_password'        => false,
			'ignore_sticky_posts' => true,
			'category__in'        => array( (int) $paddysun_related_cats[0] ),
			'post__not_in'        => array( (int) $paddysun_related_id ),
			'posts_per_page'      => 3,
			'no_found_rows'       => true,
		)
	);
	if ( $paddysun_related_q->have_posts() ) :
		?>
		<section class="np-blogyear np-related">
			<header class="np-blogyear__head">
				<h2 class="np-blogyear__title"><?php esc_html_e( '同版文章', 'paddysun-newsprint' ); ?></h2>
			</header>
			<ol class="np-blogyear__list">
				<?php
				while ( $paddysun_related_q->have_posts() ) :
					$paddysun_related_q->the_post();
					$paddysun_related_tags = wp_get_post_tags( get_the_ID(), array( 'number' => 3 ) );
					?>
					<li class="np-blogitem">
						<a class="np-blogitem__title" href="<?php echo esc_url( get_permalink() ); ?>"><?php echo esc_html( get_the_title() ); ?></a>
						<span class="np-blogitem__meta">
							<time class="np-blogitem__date" datetime="<?php echo esc_attr( get_the_date( 'Y-m-d' ) ); ?>"><?php echo esc_html( get_the_date( 'Y-m-d' ) ); ?></time>
							<?php if ( ! empty( $paddysun_related_tags ) ) : ?>
								<span class="np-blogitem__tags">
									<?php
									foreach ( $paddysun_related_tags as $paddysun_related_tag ) :
										$paddysun_related_tag_link = get_term_link( $paddysun_related_tag );
										if ( is_wp_error( $paddysun_related_tag_link ) ) {
											continue; // 词被并发删除（1.2.1 教训：get_term_link 失败不中断整页）
										}
										?>
										<a class="np-chip" href="<?php echo esc_url( $paddysun_related_tag_link ); ?>">#<?php echo esc_html( $paddysun_related_tag->name ); ?></a>
									<?php endforeach; ?>
								</span>
							<?php endif; ?>
						</span>
					</li>
					<?php
				endwhile;
				wp_reset_postdata();
				?>
			</ol>
		</section>
		<?php
	endif;
endif;
?>
<!-- /wp:html -->
