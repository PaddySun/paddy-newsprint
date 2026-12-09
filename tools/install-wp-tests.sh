#!/usr/bin/env bash
set -euo pipefail

WP_CORE_DIR="${WP_CORE_DIR:-/tmp/wordpress}"
WP_TESTS_DIR="${WP_TESTS_DIR:-/tmp/wordpress-tests-lib}"
# 默认随主题 Tested up to 走（1.3.0 起 7.2）。无 svn 兜底分支引用
# refs/heads/${WP_VERSION} 经 GitHub API 实测存在（tags/7.1、tags/7.2 不存在，
# wordpress-develop 按 WP 版本开分支而非打标签），保持不变。
WP_VERSION="${WP_VERSION:-7.2}"

if [ ! -f "$WP_CORE_DIR/wp-load.php" ]; then
  rm -rf "$WP_CORE_DIR"
  mkdir -p "$WP_CORE_DIR"
  curl -fsSL "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" | tar -xz --strip-components=1 -C "$WP_CORE_DIR"
fi

if [ ! -f "$WP_TESTS_DIR/includes/bootstrap.php" ]; then
  rm -rf "$WP_TESTS_DIR"
  mkdir -p "$WP_TESTS_DIR"
  if command -v svn >/dev/null 2>&1; then
    # 测试库必须与 WP_VERSION 配对：trunk 的测试件依赖较新核心文件，
    # 版本错配在运行期 Fatal（如 trunk mock-mailer 依赖 6.8+ 才有的 class-wp-phpmailer.php）。
    svn export --quiet "https://develop.svn.wordpress.org/tags/${WP_VERSION}/tests/phpunit/includes/" "$WP_TESTS_DIR/includes"
    svn export --quiet "https://develop.svn.wordpress.org/tags/${WP_VERSION}/tests/phpunit/data/" "$WP_TESTS_DIR/data"
  else
    tmp_dir="$(mktemp -d)"
    trap 'rm -rf "$tmp_dir"' EXIT
    curl -fsSL --retry 3 "https://github.com/WordPress/wordpress-develop/archive/refs/heads/${WP_VERSION}.tar.gz" \
      | tar -xz --strip-components=1 -C "$tmp_dir"
    cp -R "$tmp_dir/tests/phpunit/includes" "$WP_TESTS_DIR/includes"
    cp -R "$tmp_dir/tests/phpunit/data" "$WP_TESTS_DIR/data"
  fi
fi

cat > "$WP_TESTS_DIR/wp-tests-config.php" <<EOF
<?php
define( 'ABSPATH', '${WP_CORE_DIR}/' );
define( 'DB_NAME', '${WP_TESTS_DB_NAME:-wordpress_test}' );
define( 'DB_USER', '${WP_TESTS_DB_USER:-wordpress}' );
define( 'DB_PASSWORD', '${WP_TESTS_DB_PASS:-wordpress}' );
define( 'DB_HOST', '${WP_TESTS_DB_HOST:-127.0.0.1:3306}' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
define( 'WP_TESTS_DOMAIN', '${WP_TESTS_DOMAIN:-localhost}' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'PaddySun Newsprint Tests' );
define( 'WP_PHP_BINARY', 'php' );
EOF

printf '%s\n' 'WordPress core and test library are installed.'
printf '%s\n' 'Test database configuration was written from WP_TESTS_DB_* environment variables.'

