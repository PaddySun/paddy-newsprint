<?php
/**
 * 正文过滤器：标题锚点（TOC 用）、Mermaid 占位容器、表格响应式包裹。
 *
 * @package Paddysun_Newsprint
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 块注释属性 JSON 子模式（统筹派回 复测一 P1 存量修复）。
 *
 * 外层可选 attrs 组的惰性回溯原本可越过本块 `-->` 闭合吞并后续块（组合
 * 形态「language-x 块 + mermaid 块」保存时 language-x 块丢失）。此子模式
 * 用零宽前瞻禁止惰性体跨越 `-->`——块注释终止符结构上不可能出现在注释
 * 内部，故任何合法形态的匹配结果不变，而跨块回溯被结构性阻断。
 */
const PADDYSUN_NS_BLOCK_ATTRS = '\\{(?:(?!-->)[\\s\\S])*?\\}';

/**
 * 1) 为 h2/h3 附加稳定锚点 ID（已有 ID 的保留），并收集目录结构。
 * 2) 把 ```mermaid 代码块（pre>code.language-mermaid）转换为渲染占位容器，
 *    源码经 esc_attr 存入 data-src，渲染失败时前端回退显示源码。
 * 3) 为 table/figure.wp-block-table 外包一层横向滚动容器。
 */
function paddysun_ns_filter_content( $content ) {
	if ( is_admin() || ! is_string( $content ) || '' === $content ) {
		return $content;
	}

	/*
	---- 标题锚点 + 目录 ----
		只处理正文里的内容标题（wp-block-heading / 无类），跳过区块动态
		生成的标题（term-name / post-title / query-title / comments-title），
		否则插入内容里的「本期要目」等版面区块的分类名也会被编进目录。 */
	global $paddysun_ns_toc;
	$paddysun_ns_toc = array();
	$n               = 0;
	$content         = preg_replace_callback(
		'/<(h[23])(\s[^>]*)?>(.*?)<\/\1>/is',
		function ( $m ) use ( &$paddysun_ns_toc, &$n ) {
			$tag   = $m[1];
			$attr  = $m[2] ? $m[2] : '';
			$inner = $m[3];
			if ( preg_match( '/wp-block-(term-name|post-title|query-title|comments-title)/', $attr ) ) {
				return $m[0];
			}
			$n++;
			if ( preg_match( '/\sid=["\']([^"\']+)["\']/i', $attr, $idm ) ) {
				$id = $idm[1];
			} else {
				$id    = 'sec-' . $n;
				$attr .= ' id="' . esc_attr( $id ) . '"';
			}
			$paddysun_ns_toc[] = array(
				'level' => (int) $tag[1],
				'id'    => $id,
				'text'  => wp_strip_all_tags( $inner ),
			);
			return '<' . $tag . $attr . '>' . $inner . '</' . $tag . '>';
		},
		$content
	);

	/*
	---- Mermaid 占位容器（语言类可能在 <pre> 或 <code> 上：规范化与
			「附加 CSS 类」产生前者，粘贴产生后者，两者都认） ----
			双保险：无类代码块若首行为 mermaid 关键字，先在渲染层补类
			（存量/异形粘贴不再因缺类而丢容器）。注意服务端探测清单宽于
			前端渲染白名单（mermaid-init.js 仅 flowchart/sequence/class/
			state/er/mindmap/pie）：清单外图种补类后走失败回退显示源码，
			不渲染成图（审查 C-F10：原「仍可渲染」表述失实）。 */
	$content = preg_replace_callback(
		'/<pre([^>]*)>\s*<code([^>]*)>(.*?)<\/code>\s*<\/pre>/is',
		function ( $m ) {
			$classes = $m[1] . ' ' . $m[2];
			if ( false === stripos( $classes, 'language-mermaid' ) ) {
				$first = '';
				if ( preg_match( '/^\s*(?:flowchart|graph\s+(?:TD|LR|TB|RL)|sequenceDiagram|classDiagram|stateDiagram(?:-v2)?|erDiagram|journey|gantt|pie|mindmap|timeline|quadrantChart|gitGraph|sankey-beta|sankey|xychart-beta|block-beta|architecture|packet)\b/i', html_entity_decode( $m[3], ENT_QUOTES | ENT_HTML5 ) ) ) {
					$classes .= ' language-mermaid';
				} else {
					return $m[0];
				}
			}
			$src = html_entity_decode( $m[3], ENT_QUOTES | ENT_HTML5 );
			return '<div class="np-mermaid" data-src="' . esc_attr( $src ) . '"><div class="np-mermaid__fallback"><code>' . $m[3] . '</code></div></div>';
		},
		$content
	);

	/* ---- 表格滚动容器 ---- */
	$content = preg_replace_callback(
		'/(<figure[^>]*class=["\'][^"\']*wp-block-table[^"\']*["\'][^>]*>.*?<table.*?<\/table>.*?<\/figure>|<table[^>]*>.*?<\/table>)/is',
		function ( $m ) {
			// 已包裹的不重复包
			if ( false !== strpos( $m[1], 'np-table-wrap' ) ) {
				return $m[1];
			}
			return '<div class="np-table-wrap">' . $m[1] . '</div>';
		},
		$content
	);

	/*
	---- 图片惰性加载（原生 loading=lazy）---- */
	/*
	---- 图片懒加载兜底 ----
		核心只给自带 width/height 的 img 注入 loading（无尺寸则跳过，防 CLS 误判），
		外站徽章 / 友链头像等无尺寸图因此漏网。此处在核心之后逐张补：
		跳过内容前 N 张（首屏 LCP 候选，对齐核心 wp_omit_loading_attr_threshold
		默认 3），已有 loading / fetchpriority 的不动；整段无图零开销。
		Feed 分支保持 0.8.0 的旧全量行为不变（对 Feed 图片注入 lazy 属既有
	保留行为；全文/摘要/标题口径见 functions.php「Feed 输出」节。
	审查 C-F09：原「不动 feed 输出」与下方实际改写矛盾）。 */
	if ( is_feed() ) {
		if ( false === strpos( $content, 'loading=' ) ) {
			$content = str_replace( '<img ', '<img loading="lazy" decoding="async" ', $content );
		}
		return $content;
	}
	if ( preg_match_all( '/<img\s[^>]*>/i', $content, $imgs ) && count( $imgs[0] ) > 1 ) {
		$threshold = (int) apply_filters( 'wp_omit_loading_attr_threshold', 3 );
		$i         = 0;
		$content   = preg_replace_callback(
			'/<img\s[^>]*>/i',
			function ( $m ) use ( &$i, $threshold ) {
				$i++;
				$tag = $m[0];
				if ( $i <= $threshold || false !== strpos( $tag, 'loading=' ) || false !== strpos( $tag, 'fetchpriority=' ) ) {
					return $tag;
				}
				return '<img loading="lazy"' . substr( $tag, 4 );
			},
			$content
		);
	}

	return $content;
}
add_filter( 'the_content', 'paddysun_ns_filter_content', 12 );

/**
 * 评论 feed 作者名 XML 转义（1.2.0 P2③ / 审计 F-S3-1 加固）。
 *
 * 核心 feed-rss2-comments.php / feed-atom-comments.php 的 <title> 与
 * <author><name> 输出只经 ent2ncr（default-filters.php 优先级 8），无 XML
 * 转义：登记态 display_name 合法含裸 & / <（sanitize_text_field 不转 &），
 * 登录态评论后作者名原样入库，评论 feed 整份 XML 非法（阅读器拒收全份）。
 * 游客 HTTP 提交路径入库已是 &amp; 实体形态，ent2ncr 后 XML 合法。
 *
 * 本过滤器挂优先级 9（晚于核心 ent2ncr 的 8）：先把入库端的历史/实体形态
 * 解码回原字符（ENT_NOQUOTES：&amp;/&#38;→&、&lt;/&#60;→<、&gt;/&#62;→>，
 * 引号实体不动），再剥掉 XML 1.0 不允许的控制字符（\x00-\x08、\x0B、\x0C、
 * \x0E-\x1F；\t \n \r 保留——复测二 W3c 纵深加固：可达入库路径已被 kses
 * 堵死，仅直写库可种入，此处按留档建议补一层），最后 esc_html 一次性
 * 编码——三种入库形态（登录裸字符、游客实体、历史双重实体）都收敛为
 * 合法 XML 文本，且不产生 &amp;amp; 双重转义。esc_html 输出的实体在
 * dc:creator CDATA 内按字面显示，属上游核心缺陷的结构取舍（1.2.0 审计
 * F-S3-1 已裁定接受轻微显示损失换 XML 合法性）。
 *
 * @param string $text 核心链（ent2ncr 之后）的作者名。
 * @return string
 */
function paddysun_ns_filter_comment_author_rss( $text ) {
	$text = wp_specialchars_decode( (string) $text, ENT_NOQUOTES );
	$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text );
	return esc_html( $text );
}
add_filter( 'comment_author_rss', 'paddysun_ns_filter_comment_author_rss', 9 );

/*
------------------------------------------------------------
 * 区块标记规范化（保存时）。
 *
 * 古腾堡的 Markdown 粘贴路径与 WP 7.1 核心的保存标记存在三处不对称，
 * 均会导致编辑器报「区块包含意外或无效内容」，此处统一改写为合法形态：
 *
 * 1) 代码块语言：粘贴输出 <code class="language-x">、Gutenberg 插件时代
 *    存量内容带 {"language":"x"} 属性，而核心 code 区块两者都不输出——
 *    语言类改落到 <pre> 的「附加 CSS 类」上（合法形态）。
 * 2) Mermaid 丢语言：粘贴常把 ```mermaid 围栏的语言信息丢掉，成为无类
 *    代码块——内容首行匹配 mermaid 图表关键字时补 language-mermaid。
 * 3) 平铺列表：旧粘贴形态 <ul><li>…（无 list-item 内层区块），WP 7.1
 *    列表区块要求内层标记——为每个 <li> 补上 wp:list-item 注释
 *    （含嵌套列表的复杂形态保持原样，交由编辑器自身迁移）。
 * 4) 表格等宽列：粘贴产生的 <table class="has-fixed-layout"> 剥离该类
 *    ——本主题三线表约定「列宽随内容自适应」（V-09）。
 * 5) Markdown 脚注（M-01）：正文 [^id] 引用 → sup.fn 角标，文末
 *    [^id]: 定义段 → footnotes meta + wp:footnotes 区块（协议见下）。
 *
 * 注意：本函数在 content_save_pre 上收到的是「斜杠转义」数据，输出必须
 * 保持转义形态；直接对数据库原始内容调用亦安全（反斜杠仅被原样
 * 保留不改写，转义进出平衡——审查 C-F22：原「正则不涉及反斜杠」
 * 论据不准确，操作结论不变）。
 * 1.2.0-fix2（F-P3-3 及统筹追加）：斜杠形态使规则 1/3/4 的字面 class="
 * 正则全部失配（真实保存管道从未生效），1/2/3/4 四条规则统一改为
 * 「属性通配匹配 + 先 stripslashes 再经 paddysun_ns_split_tag_attrs
 * 解析校验」；校验不过的形态保持原样。
 * 幂等，可重复执行。
 * ---------------------------------------------------------- */
function paddysun_ns_normalize_block_markup( $content ) {
	if ( ! is_string( $content ) || '' === $content ) {
		return $content;
	}

	/*
	1) 代码块语言 → pre 附加类
			保存管道收到的是斜杠转义数据（class=\"…\"），字面 class=" 正则永不
			匹配（统筹追加：超出审计清单的斜杠失配修复，同规则 2）——匹配面
			放宽为属性通配，回调内先去斜杠再经 paddysun_ns_split_tag_attrs
			校验「pre 恰为 class=wp-block-code、code 恰为单个 language-x 类」，
			校验不过保持原样（与旧字面正则语义一致）；块属性 JSON 同步去斜杠
			解析。 */
	if ( false !== strpos( $content, 'language-' ) ) {
		$content = preg_replace_callback(
			'/<!-- wp:code( ' . PADDYSUN_NS_BLOCK_ATTRS . ')? -->\s*<pre([^>]*)>\s*<code([^>]*)>(.*?)<\/code>\s*<\/pre>\s*<!-- \/wp:code -->/s',
			static function ( $m ) {
				$attrs = isset( $m[1] ) && '' !== trim( $m[1] ) ? json_decode( stripslashes( $m[1] ), true ) : array();
				if ( ! is_array( $attrs ) ) {
					$attrs = array();
				}
				list( $pre_classes, $pre_rest )   = paddysun_ns_split_tag_attrs( (string) stripslashes( $m[2] ) );
				list( $code_classes, $code_rest ) = paddysun_ns_split_tag_attrs( (string) stripslashes( $m[3] ) );
				if ( array( 'wp-block-code' ) !== array_values( $pre_classes ) || '' !== $pre_rest
					|| 1 !== count( $code_classes ) || '' !== $code_rest
					|| ! preg_match( '/^language-[\w+-]+$/', (string) ( $code_classes[0] ?? '' ) ) ) {
					return $m[0];
				}
				unset( $attrs['language'] );
				$attrs['className'] = $code_classes[0];
				return '<!-- wp:code ' . wp_json_encode( $attrs ) . ' -->'
					. '<pre class="wp-block-code ' . esc_attr( $code_classes[0] ) . '">'
					. '<code>' . $m[4] . '</code></pre><!-- /wp:code -->';
			},
			$content
		);
	}

	/*
	2) 无语言代码块 + mermaid 关键字首行 → 补 language-mermaid
			（兼容 pre/code 上已带其他类、以及 wp:code 带属性 JSON 的形态——
			站长实测有粘贴形态漏转，规则放宽为「纯内容首行关键字」判定；
			属性解析须经 paddysun_ns_split_tag_attrs（F-P3-3），不再把非
			class 属性错并进类名清单） */
	if ( false !== strpos( $content, 'wp:code' ) ) {
		$content = preg_replace_callback(
			'/(<!-- wp:code(?: (' . PADDYSUN_NS_BLOCK_ATTRS . '))? -->)\s*<pre([^>]*)>\s*<code([^>]*)>\s*((?:flowchart|graph TD|graph LR|graph TB|graph RL|sequenceDiagram|classDiagram|stateDiagram(?:-v2)?|erDiagram|journey|gantt|pie|mindmap|timeline|quadrantChart|gitGraph|sankey-beta|sankey|xychart-beta|block-beta|architecture|packet)(?:[^\n<]|&[a-z#0-9]+;)*)/i',
			static function ( $m ) {
				/*
				content_save_pre 收到的是斜杠转义数据（wp_insert_post 契约，
					class=" 在其中是 class=\"），属性 JSON 与标签属性都须先去
					斜杠再解析，否则提类正则失配；输出为原始形态（无反斜杠），
					落库前核心统一的 wp_unslash 不受影响，转义进出平衡。 */
				$attrs = isset( $m[2] ) && '' !== trim( $m[2] ) ? json_decode( stripslashes( $m[2] ), true ) : array();
				if ( ! is_array( $attrs ) ) {
					$attrs = array();
				}
				$attrs['className']               = 'language-mermaid';
				list( $pre_classes, $pre_rest )   = paddysun_ns_split_tag_attrs( (string) stripslashes( $m[3] ) );
				list( $code_classes, $code_rest ) = paddysun_ns_split_tag_attrs( (string) stripslashes( $m[4] ) );
				$code_classes                     = array_values( array_filter( array_diff( $code_classes, array( 'language-mermaid', 'language-python', 'language-js', 'language-javascript' ) ) ) );
				$pre_classes                      = array_values( array_filter( array_unique( array_merge( array( 'wp-block-code', 'language-mermaid' ), $pre_classes ) ) ) );
				$code_open                        = '<code' . ( '' !== $code_rest ? ' ' . $code_rest : '' );
				if ( $code_classes ) {
					$code_open .= ' class="' . esc_attr( implode( ' ', $code_classes ) ) . '"';
				}
				return '<!-- wp:code ' . wp_json_encode( $attrs ) . ' -->'
					. '<pre' . ( '' !== $pre_rest ? ' ' . $pre_rest : '' ) . ' class="' . esc_attr( implode( ' ', $pre_classes ) ) . '">'
					. $code_open . '>' . $m[5];
			},
			$content
		);
	}

	/* 3) 平铺列表 → list-item 内层区块；<ol> 无 ordered 属性 → 补 {"ordered":true} */
	if ( false !== strpos( $content, '<!-- wp:list -->' ) ) {
		// 有序列表：核心保存标记必须带 ordered 属性，否则编辑器校验失配
		$content = preg_replace(
			'/(<!-- wp:list) -->(\s*)<(ol\b)/',
			'$1 {"ordered":true} -->$2<$3',
			$content
		);
		$content = preg_replace_callback(
			'/(<!-- wp:list(?: (?:' . PADDYSUN_NS_BLOCK_ATTRS . '))? -->)\s*<(ul|ol)([^>]*)>(.*?)<\/\2>\s*(<!-- \/wp:list -->)/s',
			static function ( $m ) {
				/*
				斜杠失配修复同规则 2（统筹追加）：属性先去斜杠再校验。
					与旧字面正则同语义：仅认恰为 class="wp-block-list" 的列表
					标签，其余属性/类在场即保持原样。 */
				list( $list_classes, $list_rest ) = paddysun_ns_split_tag_attrs( (string) stripslashes( $m[3] ) );
				if ( array( 'wp-block-list' ) !== array_values( $list_classes ) || '' !== $list_rest ) {
					return $m[0];
				}
				$inner = $m[4];
				if ( false !== strpos( $inner, 'wp:list-item' ) || false !== stripos( $inner, '<ul' ) || false !== stripos( $inner, '<ol' ) ) {
					return $m[0]; // 已是新形态或含嵌套列表，交由编辑器自身迁移
				}
				$inner = preg_replace( '/<li>(.*?)<\/li>/s', '<!-- wp:list-item --><li>$1</li><!-- /wp:list-item -->', $inner );
				return $m[1] . '<' . $m[2] . ' class="wp-block-list">' . $inner . '</' . $m[2] . '>' . $m[5];
			},
			$content
		);
	}

	/*
	4) 表格等宽列 → 内容自适应：粘贴产生的 <table class="has-fixed-layout">
		与本主题三线表的「列宽随内容」约定冲突（V-09），剥离该类（保留其他类）。 */
	if ( false !== strpos( $content, 'has-fixed-layout' ) ) {
		$content = preg_replace_callback(
			'/<table([^>]*)>/',
			static function ( $m ) {
				/*
				斜杠失配修复同规则 2（统筹追加）：属性先去斜杠再经
					paddysun_ns_split_tag_attrs 提类（类名白名单顺带剔除历史
					损坏 token），其余属性原样保留。 */
				list( $classes, $attrs ) = paddysun_ns_split_tag_attrs( (string) stripslashes( $m[1] ) );
				$classes                 = array_values(
					array_filter(
						$classes,
						static function ( $c ) {
							return 'has-fixed-layout' !== $c;
						}
					)
				);
				$table                   = '<table' . ( '' !== $attrs ? ' ' . $attrs : '' );
				if ( $classes ) {
					$table .= ' class="' . esc_attr( implode( ' ', $classes ) ) . '"';
				}
				return $table . '>';
			},
			$content
		);
	}

	/*
	5) Markdown 脚注 → core/footnotes（M-01）：正文 [^id] 引用转为
		sup.fn[data-fn] 角标，文末 [^id]: 定义段落提取入 footnotes meta，
		并补 <!-- wp:footnotes /--> 区块。幂等；已有角标（含 0.5.0 的 *
		存量与编辑器原生 uuid 形态）每次保存按出现序重编号。
		1.0.2：定义行支持段落/列表项/裸 <p> 三种块形态；定义行标签
		（[^id]: 带冒号）不再被误转为角标；早前版本已把定义行标签转成
		角标的存量文（重复角标 + 定义文字游离）在保存时自动还原修复。 */
	if ( false !== strpos( $content, '[^' ) || false !== strpos( $content, 'data-fn=' ) ) {
		$content = paddysun_ns_normalize_footnotes( $content );
	}

	return $content;
}

/**
 * 从 <pre>/<code> 标签属性串提取 class 值与其余属性（1.2.0 F-P3-3）。
 *
 * 旧实现用 `preg_replace('/^.*class="([^"]*)".*$/', '$1', 属性串)` 取类：
 * 属性串无 class 时整串被当类名清单，`id="x" style="y"` 等非 class 属性
 * 被错并进 class（畸形类名 + 属性丢失）。本函数改为单独提类，其余属性
 * 原样保留；类名按 CSS 标识符白名单（[\w-]+）过滤，历史损坏串
 * （class=&quot;…&quot; 嵌套形态，1.1.x 保存管道斜杠失配的落库遗留）重存
 * 即剔除自愈。
 *
 * @param string $attr_raw 去斜杠后的原始标签属性串（可空）。
 * @return array [ 类名 token 数组, 其余属性串（无 class，规范单空格分隔） ]。
 */
function paddysun_ns_split_tag_attrs( $attr_raw ) {
	$class_value = '';
	$rest        = (string) $attr_raw;
	if ( preg_match( '/class="([^"]*)"/', $rest, $cm ) ) {
		$class_value = $cm[1];
		$rest        = trim( preg_replace( '/\s*class="[^"]*"/', '', $rest, 1 ) );
	} else {
		$rest = trim( $rest );
	}
	$rest   = preg_replace( '/\s+/', ' ', $rest );
	$tokens = array();
	if ( '' !== $class_value ) {
		foreach ( preg_split( '/\s+/', $class_value, -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
			if ( preg_match( '/^[\w-]+$/', $token ) ) {
				$tokens[] = $token;
			}
		}
	}
	return array( $tokens, $rest );
}

/*
------------------------------------------------------------
 * 脚注归一化（与 core/footnotes 的 meta 协议对齐）
 *
 * core 协议：引用标记 <sup class="fn" data-fn="ID"><a href="#ID"
 * id="ID-link">*</a></sup>；定义存 post meta「footnotes」
 * （JSON：[{"id":"…","content":"…"}]，顺序=引用出现顺序）；
 * 文末动态区块 <!-- wp:footnotes /--> 按 meta 渲染 <ol> 列表。
 * 本转换用「脚注标签本身」作 ID（Typora 标签为字母数字，天然稳定，
 * 重复保存不漂移）；与编辑器原生插入的 uuid ID 互不冲突。
 * ---------------------------------------------------------- */

/**
 * 本次请求内暂存的脚注转换结果（content_save_pre → save_post 传递）。
 */
function paddysun_ns_footnote_stash( $set = null ) {
	static $stash = array();
	if ( null !== $set ) {
		$stash = $set;
	}
	return $stash;
}

/**
 * 暂存一条脚注定义（各块形态的提取回调共用）。
 *
 * @param array  $defs 暂存数组（引用传递）。
 * @param string $id   脚注标签。
 * @param string $text 定义内容（块内 HTML，转义形态）。
 * @return string 空串（定义行从正文移除）。
 */
function paddysun_ns_stash_footnote_def( array &$defs, $id, $text ) {
	$def_content = trim( wp_unslash( $text ) );
	$def_content = preg_replace( '/\s*<br\s*\/?>\s*/i', ' ', $def_content );
	$defs[ $id ] = is_string( $def_content ) ? $def_content : trim( wp_unslash( $text ) );
	return '';
}

/**
 * 转义形态内容上的脚注归一化（保持转义进出平衡：插入的标记不含反斜杠）。
 *
 * 角标文本写「出现序号」（与核心编辑器保存时重写锚文本为数字的行为一致，
 * 前台直接显示序号）；同一脚注多处引用共用同一序号，回链锚只在首次出现
 * 时生成（id 唯一，跳回首个引用位）。
 *
 * 1.0.2 修复：定义行按段落 / 列表项 / 裸 <p> 三种块形态提取；「[^id]:」
 * 定义标签不再被当作引用转成角标；早前版本误转产生的「块首角标 + 冒号」
 * 存量（定义文字游离、重复角标）在保存时还原为定义行后一并提取。
 *
 * 1.3.0 加固：存量修复与重编号的属性匹配不再依赖裸引号——保存管道（编辑器 /
 * REST）交给本函数的是斜杠转义数据（属性引号写作反斜杠引号），导入与迁移脚本
 * 给的是原始数据，两种都认；sup 的 class / data-fn、a 的 href / id 两种属性
 * 顺序也都认。只还原被正文引用过的定义行：某 id 仅出现在定义行自身（未被
 * 引用的书目条目）时保持原样，不被「提取后无引用即丢弃」。
 *
 * @param string $content 正文（保存管道的斜杠转义形态，或原始形态）。
 * @return string
 */
function paddysun_ns_normalize_footnotes( $content ) {
	$defs = array();

	/*
	0) 存量修复：早前版本把定义行标签 [^id]: 误转成了角标，特征是
		li/p 块内容以「角标 + 冒号」开头（正文引用后紧跟冒号的实际写作
		极少出现在块首）。还原为字面定义行，交由下面的提取统一处理。
		匹配面放宽为属性通配、回调内先去斜杠再判定（见函数注释）；只还原
		被正文引用过的定义行：先数清各 id 落在定义行上的次数，与全文
		data-fn 总次数相减不足 1 的（仅定义行自身）保持原样。 */
	$def_line    = '/(<(?:li|p)[^>]*>)(\s*)<sup\b([^>]*)>(\s*)<a\b([^>]*)>[^<]*<\/a>(\s*)<\/sup>(\s*):/s';
	$on_def_line = array();
	if ( preg_match_all( $def_line, $content, $dl ) ) {
		foreach ( $dl[3] as $i => $sup_attrs ) {
			$id = paddysun_ns_footnote_def_line_id( $sup_attrs, $dl[5][ $i ] );
			if ( '' !== $id ) {
				$on_def_line[ $id ] = isset( $on_def_line[ $id ] ) ? $on_def_line[ $id ] + 1 : 1;
			}
		}
	}
	$ref_total = array();
	if ( preg_match_all( '/data-fn=\\\\?"([A-Za-z0-9_-]+)\\\\?"/', $content, $rm ) ) {
		$ref_total = array_count_values( $rm[1] );
	}

	$content = preg_replace_callback(
		$def_line,
		static function ( $m ) use ( $on_def_line, $ref_total ) {
			$id = paddysun_ns_footnote_def_line_id( $m[3], $m[5] );
			if ( '' === $id || ( $ref_total[ $id ] - $on_def_line[ $id ] ) < 1 ) {
				return $m[0];
			}
			return $m[1] . $m[2] . '[^' . $id . ']:' . $m[7];
		},
		$content
	);

	/* 1a) 定义段：段落区块形态 [^id]: text → 移除并暂存 */
	$content = preg_replace_callback(
		'/<!-- wp:paragraph(?: (?:' . PADDYSUN_NS_BLOCK_ATTRS . '))? -->\s*<p>\s*\[\^([A-Za-z0-9_-]+)\]:\s*(.*?)<\/p>\s*<!-- \/wp:paragraph -->/s',
		static function ( $m ) use ( &$defs ) {
			return paddysun_ns_stash_footnote_def( $defs, $m[1], $m[2] );
		},
		$content
	);

	/*
	1b) 定义段：列表项形态（1.0.1 起真实写作常用 "- [^id]: text"，此前
		完全不被识别，导致定义不入 meta 且标签被二次转成角标） */
	$content = preg_replace_callback(
		'/<!-- wp:list-item -->\s*<li[^>]*>\s*\[\^([A-Za-z0-9_-]+)\]:\s*(.*?)<\/li>\s*<!-- \/wp:list-item -->/s',
		static function ( $m ) use ( &$defs ) {
			return paddysun_ns_stash_footnote_def( $defs, $m[1], $m[2] );
		},
		$content
	);

	/* 1c) 定义段：无区块注释的裸 <p>（经典/自由形态粘贴） */
	$content = preg_replace_callback(
		'/<p>\s*\[\^([A-Za-z0-9_-]+)\]:\s*(.*?)<\/p>/s',
		static function ( $m ) use ( &$defs ) {
			return paddysun_ns_stash_footnote_def( $defs, $m[1], $m[2] );
		},
		$content
	);

	/* 1d) 定义项提空后的空列表容器一并移除（避免残留空 wp:list） */
	$content = preg_replace(
		'/<!-- wp:list(?: (?:' . PADDYSUN_NS_BLOCK_ATTRS . '))? -->\s*<(ol|ul)[^>]*>\s*(?:<!-- \/wp:list-item -->)?\s*<\/\1>\s*<!-- \/wp:list -->/s',
		'',
		$content
	);

	/*
	2) 引用：[^id] → sup 角标（跳过 pre/code 片段，代码示例里的 [^] 不动；
		后跟冒号的定义标签 [^id]: 不在此转换——已由 1) 提取，漏网的定义行
		标签保持字面可见，不再制造重复角标） */
	$ref_ids   = array();
	$ordinals  = array();
	$seen      = array();
	$segments  = preg_split( '/(<pre[\s>].*?<\/pre>|<code[\s>].*?<\/code>)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
	$converted = false;
	if ( is_array( $segments ) ) {
		foreach ( $segments as $i => $seg ) {
			if ( $i % 2 ) {
				continue; // 偶数索引为普通内容，奇数为捕获的分隔片段
			}
			$segments[ $i ] = preg_replace_callback(
				'/\[\^([A-Za-z0-9_-]+)\](?!\s*:)/',
				static function ( $m ) use ( &$ref_ids, &$ordinals, &$seen, &$converted ) {
					$id        = $m[1];
					$ref_ids[] = $id;
					if ( ! isset( $seen[ $id ] ) ) {
						$seen[ $id ]     = count( $seen ) + 1;
						$ordinals[ $id ] = $seen[ $id ];
					}
					$converted = true;
					$esc       = esc_attr( $id );
					$num       = $seen[ $id ];
					// 回链锚只在首次出现时带 id（多处引用跳回首个引用位）
					static $first_done = array();
					$id_attr           = isset( $first_done[ $id ] ) ? '' : ' id="' . $esc . '-link"';
					$first_done[ $id ] = true;
					return '<sup class="fn" data-fn="' . $esc . '"><a href="#' . $esc . '"' . $id_attr . '>' . $num . '</a></sup>';
				},
				$seg
			);
		}
		$content = implode( '', $segments );
	}

	/* 既有角标重编号（0.5.0 存量 * 形态 / 引用增删后的序号漂移），幂等 */
	$renumbered = paddysun_ns_renumber_footnote_refs( $content );

	if ( ! $defs && ! $converted && ! $renumbered ) {
		return $content; // 纯文本里的 [^ 假阳性（如代码块内），不动
	}
	$content = $renumbered;

	/* 补文末脚注区块（已有则不重复） */
	if ( false === strpos( $content, 'wp:footnotes' ) && ( $converted || $defs ) ) {
		$content = rtrim( $content ) . "\n\n<!-- wp:footnotes /-->";
	}

	if ( $converted || $defs ) {
		paddysun_ns_footnote_stash(
			array(
				'defs' => $defs,
				'ids'  => $ref_ids,
			)
		);
	}
	return $content;
}

/**
 * 「块首角标 + 冒号」定义行里的脚注 id：角标须带 fn 类与 data-fn，锚点 href
 * 指向同名目标；属性顺序不限。入参是原始（可能带斜杠转义）的属性串。
 *
 * @param string $sup_attrs    <sup> 的属性串。
 * @param string $anchor_attrs <a> 的属性串。
 * @return string 脚注 id；不是这种形态的脚注角标时为空串。
 */
function paddysun_ns_footnote_def_line_id( $sup_attrs, $anchor_attrs ) {
	$sup   = stripslashes( (string) $sup_attrs );
	$attrs = stripslashes( (string) $anchor_attrs );
	if ( false === strpos( $sup, 'fn' ) || ! preg_match( '/\bdata-fn="([A-Za-z0-9_-]+)"/', $sup, $dm ) ) {
		return '';
	}
	if ( false === strpos( $attrs, 'href="#' . $dm[1] . '"' ) ) {
		return '';
	}
	return $dm[1];
}

/**
 * 重编号正文脚注角标：按出现顺序为每个 data-fn 重新写序号锚文本，
 * 回链锚 id 只保留在每个脚注的首次出现（多处引用共用目标）。
 * 顺带把 0.5.0 存量的 `*` 锚文本升为序号。幂等。
 *
 * @param string $content 正文（转义或未转义形态皆可）。
 * @return string 重编号后的内容；无脚注时原样返回。
 */
function paddysun_ns_renumber_footnote_refs( $content ) {
	if ( false === strpos( $content, 'data-fn=' ) ) {
		return $content;
	}
	$order  = array();
	$counts = 0;
	$out    = preg_replace_callback(
		'/<sup\b([^>]*)>\s*<a href=\\\\?"#([^"\\\\]+)\\\\?"([^>]*)>\s*(?:\*|\d+)\s*<\/a>\s*<\/sup>/',
		static function ( $m ) use ( &$order, &$counts ) {
			/*
			 * 只处理脚注角标（sup 带 fn 类与 data-fn 属性）。属性串先去斜杠再判定：
			 * 保存管道交给本函数的是斜杠转义数据（href 后的引号带反斜杠），按
			 * 裸引号写的正则与 id 属性替换在其中永不匹配，重编号在编辑器保存时
			 * 会整段落空。
			 */
			$sup  = stripslashes( $m[1] );
			$rest = stripslashes( $m[3] );
			if ( false === strpos( $sup, 'fn' ) || ! preg_match( '/data-fn="([^"]+)"/', $sup, $dm ) ) {
				return $m[0];
			}
			$id = $dm[1]; // data-fn 为准（href 应与之相等）
			$counts++;
			if ( ! isset( $order[ $id ] ) ) {
				$order[ $id ] = count( $order ) + 1;
			}
			$num = $order[ $id ];
			// 首次出现保留（或补上）回链 id，后续出现去掉。static 状态按
			// 文章分区：归档页连续渲染多篇时若不重置，第二篇起首引用的
			// 回链 id 会被上一篇文章的同名脚注吃掉，跳回静默失效。
			static $first      = array();
			static $first_post = null;
			$np_fn_post_id     = (int) get_the_ID();
			if ( $np_fn_post_id !== $first_post ) {
				$first      = array();
				$first_post = $np_fn_post_id;
			}
			if ( isset( $first[ $id ] ) ) {
				$attrs = preg_replace( '/\s*id="[^"]*"/', '', $rest );
			} else {
				$first[ $id ] = true;
				if ( preg_match( '/\s*id="[^"]*"/', $rest ) ) {
					$attrs = preg_replace( '/\s*id="[^"]*"/', ' id="' . esc_attr( $id ) . '-link"', $rest );
				} else {
					$attrs = $rest . ' id="' . esc_attr( $id ) . '-link"';
				}
			}
			return '<sup class="fn" data-fn="' . esc_attr( $id ) . '"><a href="#' . esc_attr( $id ) . '"' . $attrs . '>' . $num . '</a></sup>';
		},
		$content
	);
	if ( $counts ) {
		paddysun_ns_footnote_order_stash( $order );
	}
	return is_string( $out ) ? $out : $content;
}

/**
 * 重编号通道的顺序暂存（迁移脚本据此重建 footnotes meta 顺序）。
 */
function paddysun_ns_footnote_order_stash( $set = null ) {
	static $order = array();
	if ( null !== $set ) {
		$order = array_values( (array) $set );
	}
	return $order;
}

/**
 * 保存后同步 footnotes meta：引用顺序 + 定义内容合并既有条目
 * （编辑器原生插入的脚注不受影响）。本次请求发生过转换或重编号时执行。
 *
 * 没有定义可写的引用不写空条目；一条可写的定义都没有时（如 WXR 导入
 * 先插文章、后挂元数据）既有 meta 原样保留——空列表会让文末脚注区块
 * 渲染成一列只有回链的空项。
 */
function paddysun_ns_sync_footnotes_meta( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
		return;
	}
	$stash       = paddysun_ns_footnote_stash();
	$order_stash = paddysun_ns_footnote_order_stash();
	if ( empty( $stash ) && empty( $order_stash ) ) {
		return;
	}

	/* 数据库已是未转义形态；按最终内容里的引用顺序编号 */
	if ( ! preg_match_all( '/data-fn="([^"]+)"/', $post->post_content, $m ) ) {
		paddysun_ns_footnote_stash( array() );
		paddysun_ns_footnote_order_stash( array() );
		return;
	}
	$order = $m[1];
	$defs  = isset( $stash['defs'] ) && is_array( $stash['defs'] ) ? $stash['defs'] : array();

	$existing = array();
	$raw      = get_post_meta( $post_id, 'footnotes', true );
	if ( is_string( $raw ) && '' !== $raw ) {
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $entry ) {
				if ( ! empty( $entry['id'] ) ) {
					$existing[ $entry['id'] ] = is_array( $entry ) ? $entry : array();
				}
			}
		}
	}

	$list = array();
	$seen = array();
	foreach ( $order as $id ) {
		if ( isset( $seen[ $id ] ) ) {
			continue;
		}
		$seen[ $id ] = true;
		if ( isset( $defs[ $id ] ) && is_string( $defs[ $id ] ) && '' !== $defs[ $id ] ) {
			$entry_content = $defs[ $id ];
		} elseif ( isset( $existing[ $id ]['content'] ) && is_string( $existing[ $id ]['content'] ) && '' !== $existing[ $id ]['content'] ) {
			$entry_content = $existing[ $id ]['content'];
		} else {
			continue; // 没有定义可写：不捏造空条目
		}
		$list[] = array(
			'id'      => $id,
			'content' => $entry_content,
		);
	}

	if ( ! $list ) {
		paddysun_ns_footnote_stash( array() );      // 消费即清空，防串写
		paddysun_ns_footnote_order_stash( array() );
		return;
	}
	update_post_meta( $post_id, 'footnotes', wp_slash( wp_json_encode( $list ) ) );
	paddysun_ns_footnote_stash( array() );
	paddysun_ns_footnote_order_stash( array() );
}
add_action( 'save_post', 'paddysun_ns_sync_footnotes_meta', 20, 2 );

/**
 * MD 转换路径（REST / 复制按钮 / llms-full）里 the_content 顶层渲染
 * core/footnotes 时没有 postId 上下文（模板里由 post-content 包装提供），
 * 区块会渲染为空——此处按转换目标文章补上下文。
 */
function paddysun_ns_md_context_post_id( $set = null ) {
	static $pid = 0;
	if ( null !== $set ) {
		$pid = (int) $set;
	}
	return $pid;
}

function paddysun_ns_footnotes_render_context( $context, $block ) {
	if ( 'core/footnotes' === ( $block['blockName'] ?? '' ) && empty( $context['postId'] ) ) {
		$pid = paddysun_ns_md_context_post_id();
		if ( $pid ) {
			$context['postId'] = $pid;
		}
	}
	return $context;
}
add_filter( 'render_block_context', 'paddysun_ns_footnotes_render_context', 10, 2 );
add_filter( 'content_save_pre', 'paddysun_ns_normalize_block_markup' );

/**
 * 取当前文章目录（须在 the_content 之后调用）。
 * h2 数量 ≥ 3 才值得显示目录盒。
 *
 * @param string $extra_class 附加类（悬浮形态传 np-toc--float）。
 */
function paddysun_ns_get_toc( $extra_class = '' ) {
	global $paddysun_ns_toc;
	if ( empty( $paddysun_ns_toc ) ) {
		return '';
	}
	$h2 = 0;
	foreach ( $paddysun_ns_toc as $item ) {
		if ( 2 === $item['level'] ) {
			++$h2;
		}
	}
	if ( $h2 < 3 ) {
		return '';
	}

	$class = trim( 'np-toc ' . $extra_class );
	/*
	0.7.2 站长要求：details/summary 提供「收起/拉出」（原生开合零 JS、
		键盘可达、读屏自动播报展开态）；两态文案都在 DOM 里由 CSS 切换显示。
		1.0.0 站长验收反馈：默认收起（拉出才展开）。 */
	$html = '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr__( '文章目录', 'paddysun-newsprint' ) . '">'
		. '<details class="np-toc__box">'
		. '<summary class="np-toc__title"><span class="np-toc__title-text">' . esc_html__( '目 录', 'paddysun-newsprint' ) . '</span>'
		. '<span class="np-toc__toggle" aria-hidden="true"><span class="np-toc__toggle-in">' . esc_html__( '收起', 'paddysun-newsprint' ) . '</span><span class="np-toc__toggle-out">' . esc_html__( '拉出', 'paddysun-newsprint' ) . '</span></span></summary>'
		. '<ol>';
	foreach ( $paddysun_ns_toc as $item ) {
		$cls   = 3 === $item['level'] ? ' class="np-toc__sub"' : '';
		$html .= '<li' . $cls . '><a href="#' . esc_attr( $item['id'] ) . '">' . esc_html( $item['text'] ) . '</a></li>';
	}
	$html .= '</ol></details></nav>';
	return $html;
}
