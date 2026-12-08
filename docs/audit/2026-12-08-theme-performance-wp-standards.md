# PaddySun Newsprint 全主题审查记录

- **审计基线**：`a6cd0e742903f83f473ffee86c7511a9eefa4f09`
- **对应版本**：1.3.0
- **审计范围**：主题全部 PHP/JS/CSS、templates/、parts/、patterns/、inc/、vendor 资源、enqueue/localize、缓存与 REST 路径。
- **执行日期**：2026-12-08
- **本次状态**：仅审计与建议，未执行业务修复。

## 检查结果

- 35 个主题 PHP：`php -l` 全部通过。
- 23 个主题 JS：`node --check` 全部通过。
- JSON 文件：全部通过解析。
- 主题自有代码未发现语法阻塞问题。
- 尚未有可运行的 WordPress 集成测试、PHPCS、PHPStan、Query Monitor 或 Lighthouse 基线。

## 确认的性能/规范问题

### P1 — 随机文章接口使用 `ORDER BY RAND()`

- **位置**：`paddysun-newsprint/inc/engagement.php:298-311`
- **证据**：公开 `/paddysun/v1/random-post` 每次用 `WP_Query` 的 `orderby => rand`，即使只取一条 ID 也需要对候选集合随机排序。
- **影响**：文章数与请求量增长后增加数据库 CPU、排序临时表和连接压力。
- **建议**：改用 ID 范围抽样、短 TTL 候选 ID 缓存或可索引伪随机方案。

### P1 — 多语言档案馆无界加载全部文章

- **位置**：`paddysun-newsprint/patterns/blog-archive.php:135-188`
- **证据**：`get_posts()` 使用 `posts_per_page => -1`，随后逐文章读取标签并对完整正文进行字符统计。
- **影响**：缓存重建时 PHP 内存、CPU 和请求时间随文章量线性增长。
- **建议**：批量关系查询、SQL 聚合统计、分批/异步重建。

### P1 — 单语言档案馆缓存重建仍无界扫描

- **位置**：`paddysun-newsprint/patterns/blog-archive.php:219-242`
- **证据**：全量查询发布文章，再构造全量标签关系 `IN (...)` 列表。
- **影响**：缓存失效时首个前台请求承担不可控的结果集、SQL 和 HTML 构建成本。
- **建议**：游标/分批读取，数据缓存与 HTML 缓存分离，设置重建预算并异步预热。

### P1 — 首页分类排序与展示查询重复

- **位置**：`paddysun-newsprint/inc/block-hooks.php:427-479`、`paddysun-newsprint/patterns/sections.php:17-39`
- **证据**：先对每个分类调用一次 `get_posts()` 获取最新文章用于排序，随后每个分类的 block query loop 再查询展示文章。
- **影响**：分类数增加时查询数线性增加；缓存回源时影响 TTFB。
- **建议**：批量取得分类与最新文章并复用结果，或缓存分类排序结果。

### P1 — 多语言标签索引逐标签/逐文章状态查询

- **位置**：`paddysun-newsprint/patterns/tag-index.php:105-151`
- **证据**：循环 `get_objects_in_term()`，再对每个文章 ID 调用 `get_post_status()`。
- **影响**：多语言索引重建时查询量和 PHP 处理量随关系数增长。
- **建议**：一次批量取得发布文章集合，避免逐 ID 状态查询，分批或异步重建。

### P2 — 相关文章标签逐文章查询

- **位置**：`paddysun-newsprint/patterns/article-related.php:14-62`
- **证据**：最多 3 篇相关文章循环调用 `wp_get_post_tags()`，再逐标签生成链接。
- **影响**：冷对象缓存或页面回源时增加查询和 TTFB。
- **建议**：批量预取标签，或对片段做短 TTL fragment cache；先用 Query Monitor 测量。

### P2 — 评论分页额外执行评论总数查询

- **位置**：`paddysun-newsprint/inc/engagement.php:151-164`
- **证据**：每次分页渲染直接 `SELECT COUNT(*)` 顶层已审核评论。
- **影响**：评论分页页面增加数据库计数开销。
- **建议**：复用核心分页上下文或请求级缓存，确认索引后再决定是否改造。

### P2 — 修改 JS 后固定资源版本未同步

- **位置**：`paddysun-newsprint/functions.php:16,127-208`
- **证据**：`a6cd0e74` 修改 `comments-fold.js` 与 `engagement.js`，但自有脚本仍使用 `PADDYSUN_NS_VERSION`=`1.3.0`。
- **影响**：浏览器/CDN 可能继续使用旧 JS，导致修复间歇性不生效。
- **建议**：统一使用 `filemtime()`/构建哈希，或在发布流程强制检查 JS 变更必须改变资源版本。

### P2 — 评论分页替换累计 window 级监听器

- **位置**：`assets/js/comments-form.js:47-48,100-103`、`assets/js/comments-page.js:45-56`
- **证据**：每次换入评论表单都注册 `resize`/`pageshow`，旧表单移除后监听器仍由 `window` 持有。
- **影响**：多次翻页后无效闭包、布局测量和内存占用累积。
- **建议**：单一委托监听器，或为表单/评论区增加 destroy 与解绑流程。

### P2 — 广告失败探测重复请求第三方脚本

- **位置**：`assets/js/ad-slots.js:61-84,184-195`
- **证据**：脚本插入执行后，探测阶段再次对每个 `script[src]` `fetch(..., cache:'no-store')`。
- **影响**：额外网络、带宽、第三方请求计数和潜在副作用。
- **建议**：复用原加载状态、URL 去重或联盟就绪标记，避免无条件重取。

### P2 — Mermaid 单文件较大

- **位置**：`assets/vendor/mermaid/mermaid.min.js`
- **证据**：约 3.57 MB；命中任意 Mermaid 内容即加载完整 bundle。
- **影响**：移动端传输、解析、内存和主线程成本明显。
- **建议**：服务端预渲染、视口延迟加载、按类型拆包或缩小实际支持子集。

## 需要线上/集成环境验证的风险

1. `inc/cache.php:160-188` 在 `template_redirect` 检查已有 `Set-Cookie`/`Cache-Control`，需要确认后续插件是否追加个性化响应头。
2. 主题只实现 `Last-Modified`，未实现 ETag；需确认 CDN/服务器是否已生成或覆盖 ETag。
3. 首页实际 SQL 数量、对象缓存命中率、冷/热缓存 TTFB 尚未通过 Query Monitor 验证。
4. Mermaid、KaTeX、Highlight 对 LCP、INP、主线程阻塞的实际影响尚未通过 Lighthouse/WebPageTest 验证。
5. 多语言（Polylang/WPML）路径尚未在真实插件环境运行。

## 后续建议优先级

1. 避免 `ORDER BY RAND()`。
2. Mermaid 延迟加载或缩小 bundle。
3. 自动化资源版本失效机制。
4. 档案馆全量重建分批/预算化。
5. 合并首页分类排序与展示查询。
6. 修复评论分页全局监听器生命周期。
7. 去除广告脚本重复探测。
8. 优化多语言档案馆/标签索引 N+1。
9. 批量预取相关文章标签。
10. 补齐 WordPress 集成测试、PHPCS、PHPStan 与 CI。

> 本文件是审计记录，不代表这些建议已经实施。
