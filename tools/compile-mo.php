<?php
/**
 * 纯 PHP 的 PO → MO 编译器：不依赖 gettext msgfmt / wp-cli，本机 PHP 直跑。
 *
 * 用法：php tools/compile-mo.php <input.po> <output.mo>
 *
 * 支持：msgctxt / msgid / msgid_plural / msgstr / msgstr[N]、多行续行、
 * 标准转义（\n \t \r \" \\ \0）；注释行忽略。写盘后自校验：重新解析
 * 生成的 MO 与 PO 解析出的条目逐一比对（含 msgctxt 与复数形态），
 * 不一致 exit 1、一致输出 OK。
 *
 * MO 布局（GNU gettext 小端格式，WordPress pomo 读取器兼容）：
 *   7×4B 头（magic 0x950412de、version、条数、S/T 表偏移、哈希表大小/偏移）
 *   S 表（msgid 的 length/offset 对）+ T 表（msgstr 同）+ 字符串数据区。
 * msgid 带 msgctxt 时存 "context\x04msgid"；复数存 "id\0plural"，译文
 * 按索引 \0 连接。
 */

if ( ! defined( 'PHP_BINARY' ) ) {
	exit;
}

if ( $argc < 3 ) {
	fwrite( STDERR, "Usage: php compile-mo.php <input.po> <output.mo>\n" );
	exit( 2 );
}

$po_path = $argv[1];
$mo_path = $argv[2];
if ( ! is_readable( $po_path ) ) {
	fwrite( STDERR, "FAIL: cannot read {$po_path}\n" );
	exit( 1 );
}

/** 解码 PO 字符串字面量（去掉首尾引号 + 转义还原）。 */
function np_po_unquote( $s ) {
	$s = (string) substr( $s, 1, -1 );
	return preg_replace_callback(
		'/\\\\(n|t|r|"|\\\\|0)/',
		static function ( $m ) {
			switch ( $m[1] ) {
				case 'n':
					return "\n";
				case 't':
					return "\t";
				case 'r':
					return "\r";
				case '"':
					return '"';
				case '0':
					return "\0";
				default:
					return '\\';
			}
		},
		$s
	);
}

/** 解析 PO 文件为条目数组（含头部条目 msgid ""）。 */
function np_po_parse( $path ) {
	/* 空行是条目分隔符：不能 SKIP_EMPTY_LINES（否则全文件解析成一条） */
	$lines   = file( $path, FILE_IGNORE_NEW_LINES );
	$entries = array();
	$cur     = null;
	$state   = null; // 正在接收续行的字段：ctx|id|plural|str<N>

	$push = function () use ( &$cur, &$entries, &$state ) {
		if ( null !== $cur ) {
			ksort( $cur['translations'] );
			$entries[] = $cur;
		}
		$cur   = null;
		$state = null;
	};

	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			$push();
			continue;
		}
		if ( '#' === $line[0] ) {
			continue; // 注释（#/#./#:/#,）不参与编译
		}
		if ( preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(.*)$/', $line, $m ) ) {
			$str = np_po_unquote( $m[3] );
			if ( null === $cur ) {
				$cur = array(
					'context'      => '',
					'id'           => '',
					'plural'       => null,
					'translations' => array(),
				);
			}
			$kw = $m[1];
			if ( 'msgctxt' === $kw ) {
				$cur['context'] = $str;
				$state          = 'ctx';
			} elseif ( 'msgid_plural' === $kw ) {
				$cur['plural'] = $str;
				$state         = 'plural';
			} elseif ( 'msgid' === $kw ) {
				$cur['id'] = $str;
				$state     = 'id';
			} else {
				$n                          = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
				$cur['translations'][ $n ] = $str;
				$state                      = 'str' . $n;
			}
			continue;
		}
		if ( '"' === $line[0] && null !== $state ) {
			// 续行：追加到当前字段
			$str = np_po_unquote( $line );
			if ( 'ctx' === $state ) {
				$cur['context'] .= $str;
			} elseif ( 'id' === $state ) {
				$cur['id'] .= $str;
			} elseif ( 'plural' === $state ) {
				$cur['plural'] .= $str;
			} else {
				$n = (int) substr( $state, 3 );
				$cur['translations'][ $n ] .= $str;
			}
		}
	}
	$push();
	return $entries;
}

/** 编译条目数组为 MO 二进制（小端）。 */
function np_mo_compile( array $entries ) {
	$count = count( $entries );
	$ids   = array();
	$strs  = array();
	foreach ( $entries as $e ) {
		$id = ( '' !== $e['context'] ? $e['context'] . "\x04" : '' ) . $e['id'];
		if ( null !== $e['plural'] && '' !== $e['id'] ) {
			$id .= "\0" . $e['plural'];
		}
		ksort( $e['translations'] );
		$ids[]  = $id;
		$strs[] = implode( "\0", $e['translations'] );
	}

	$header_size = 7 * 4;
	$s_off       = $header_size;
	$t_off       = $s_off + $count * 8;
	$data_off    = $t_off + $count * 8;

	$s_table = '';
	$t_table = '';
	$data    = '';
	$pos     = $data_off;
	for ( $i = 0; $i < $count; $i++ ) {
		$s_table .= pack( 'VV', strlen( $ids[ $i ] ), $pos );
		$data    .= $ids[ $i ] . "\0";
		$pos     += strlen( $ids[ $i ] ) + 1;
	}
	for ( $i = 0; $i < $count; $i++ ) {
		$t_table .= pack( 'VV', strlen( $strs[ $i ] ), $pos );
		$data    .= $strs[ $i ] . "\0";
		$pos     += strlen( $strs[ $i ] ) + 1;
	}

	return pack( 'VVVVVVV', 0x950412de, 0, $count, $s_off, $t_off, 0, $data_off ) . $s_table . $t_table . $data;
}

/** 解析 MO 二进制（自校验用），还原为与 PO 同构的条目数组。 */
function np_mo_parse( $bytes ) {
	$header = unpack( 'Vmagic/Vrevision/Vcount/Vs_off/Vt_off/Vh_size/Vh_off', substr( $bytes, 0, 28 ) );
	if ( 0x950412de !== $header['magic'] ) {
		return null; // 仅支持小端（本工具只产出小端）
	}
	$count = $header['count'];
	$out   = array();
	for ( $i = 0; $i < $count; $i++ ) {
		$s = unpack( 'Vlen/Voff', substr( $bytes, $header['s_off'] + $i * 8, 8 ) );
		$t = unpack( 'Vlen/Voff', substr( $bytes, $header['t_off'] + $i * 8, 8 ) );
		$id  = substr( $bytes, $s['off'], $s['len'] );
		$str = substr( $bytes, $t['off'], $t['len'] );

		$context = '';
		$pos     = strpos( $id, "\x04" );
		if ( false !== $pos ) {
			$context = substr( $id, 0, $pos );
			$id      = substr( $id, $pos + 1 );
		}
		$plural = null;
		$pos    = strpos( $id, "\0" );
		if ( false !== $pos ) {
			$plural = substr( $id, $pos + 1 );
			$id     = substr( $id, 0, $pos );
		}
		$out[] = array(
			'context'      => $context,
			'id'           => $id,
			'plural'       => $plural,
			'translations' => explode( "\0", $str ),
		);
	}
	return $out;
}

$po_entries = np_po_parse( $po_path );
if ( ! $po_entries ) {
	fwrite( STDERR, "FAIL: no entries parsed from {$po_path}\n" );
	exit( 1 );
}

$mo_bytes = np_mo_compile( $po_entries );
if ( false === file_put_contents( $mo_path, $mo_bytes ) ) {
	fwrite( STDERR, "FAIL: cannot write {$mo_path}\n" );
	exit( 1 );
}

/* ---- 自校验：重解析 MO 与 PO 条目逐一比对 ---- */
$roundtrip = np_mo_parse( file_get_contents( $mo_path ) );
if ( null === $roundtrip || count( $roundtrip ) !== count( $po_entries ) ) {
	fwrite( STDERR, "FAIL: MO roundtrip count mismatch\n" );
	exit( 1 );
}
foreach ( $po_entries as $i => $e ) {
	$m = $roundtrip[ $i ];
	if ( $m['context'] !== $e['context'] || $m['id'] !== $e['id'] || $m['plural'] !== $e['plural'] ) {
		fwrite( STDERR, "FAIL: entry {$i} key mismatch\n" );
		exit( 1 );
	}
	$mt = $m['translations'];
	ksort( $mt );
	$et = $e['translations'];
	ksort( $et );
	if ( array_values( $mt ) !== array_values( $et ) ) {
		fwrite( STDERR, "FAIL: entry {$i} translation mismatch\n" );
		exit( 1 );
	}
}

printf( "OK (%d entries, %s -> %s, %d bytes)\n", count( $po_entries ), basename( $po_path ), basename( $mo_path ), strlen( $mo_bytes ) );
