# Paddy Newsprint

![Paddy Newsprint · 生产站真实内容在桌面 / 平板 / 手机三端的自适应](docs/img/cover.webp)

![版本 1.3.0](https://img.shields.io/badge/version-1.3.0-6b1f1f)
![WordPress 7.1+](https://img.shields.io/badge/WordPress-7.1%2B-21759b?logo=wordpress&logoColor=white)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)
![许可证 GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

报纸风格的中文 WordPress 块主题：完整头版、双耳报头、三栏内容与适合长文的阅读排印。Markdown 写作流、KaTeX 公式、Mermaid 图表、代码高亮、失效图艺术品兜底；站点编辑器所见即所得，主题资产全部本地加载。1.2 起内置报纸风出站邮件模板（六类核心邮件适配器 +「外观 → 邮件」设置页）、评论回复通知（逐评论退订 + 确认页）与评论区「投递凭单」。

完整功能清单与逐版更新日志在主题包内的 [paddysun-newsprint/readme.txt](paddysun-newsprint/readme.txt)；产品页与下载见 [www.paddysun.top/paddy-newsprint](https://www.paddysun.top/paddy-newsprint)；安全漏洞报告渠道见 [SECURITY.md](SECURITY.md)；许可证见 [LICENSE](LICENSE)（GPLv2 or later，本分发行使 GPLv3 选项）。

## 最新版本

- **1.3.0**（未发布 · 代码预览，下载仍为下方 1.2.1）：文章互动层——点赞 / 分享 / 评论点赞（纯图标，不显示计数） / 悬浮快捷栏 / 同版文章；评论回跳缓存修复（回跳带 `np_comment=1` 由 EdgeOne 强制回源，模板 `docs/edgeone-cache-rules-template.json`）；Last-Modified 纳入主题部署时间（部署即自失效）。
- **1.2.1**（2026/12/05）：[国内下载 · cos.paddysun.top](https://cos.paddysun.top/paddy-newsprint/rel/paddy-newsprint-1.2.1.zip) / [GitHub Releases](https://github.com/PaddySun/paddy-newsprint/releases)
- 文件名 `paddy-newsprint-1.2.1.zip`，5,458,447 字节、242 个主题文件，SHA-256 `fdf71d930583315816f7f84bea1f411164dc49e1efa44048421f3e3eb5ab047e`
- 校验：`certutil -hashfile paddy-newsprint-1.2.1.zip SHA256`（Windows）或 `sha256sum paddy-newsprint-1.2.1.zip`
- 安装：后台「外观 → 主题 → 上传主题」，包内目录 `paddysun-newsprint/`
- 发布说明：[release/RELEASE-1.2.1.md](release/RELEASE-1.2.1.md)；完整更新日志见主题包内 readme.txt 的 Changelog 节；各历史版本的发布文档在 [release/](release/) 目录

## 效果展示

![首页 · 报纸版面](docs/img/01-homepage.webp)

**首页 · 报纸版面** —— 头条三栏、订阅区与本期要目分类网格。

![编辑器 · LaTeX 源码](docs/img/03-math-editor-latex.webp)

**编辑器 · LaTeX 源码** —— 直接写公式，不装额外块。

![前台 · 公式渲染](docs/img/04-math-frontend-render.webp)

**前台 · 公式渲染** —— KaTeX 随需加载，行内与块级按排印风格呈现。

![编辑器 · Mermaid 源码](docs/img/05-mermaid-editor-source.webp)

**编辑器 · Mermaid 源码** —— 代码块标记 mermaid 语言即被识别。

![前台 · 图表渲染](docs/img/06-mermaid-frontend-render.webp)

**前台 · 图表渲染** —— 白名单图型经沙箱渲染与结构化清洗后输出 SVG。

![代码块 · 高亮与复制](docs/img/07-code-block-highlighting.webp)

**代码块 · 高亮与复制** —— 多语言高亮，一键复制。

![脚注 · 交叉引用](docs/img/08-cross-reference.webp)

**脚注 · 交叉引用** —— 角标按出现顺序编号，回链直达引用位置。

![引用块 · 排版](docs/img/09-post-quote-style.webp)

**引用块 · 排版** —— 规线与铅字的引文语言。

![表格 · 列宽自适应](docs/img/10-table-auto-column-width.webp)

**表格 · 列宽自适应** —— 列宽随内容伸缩；移动端宽表自动收起展开。

![失效图 · 艺术品兜底](docs/img/11-broken-image-artwork-fallback.webp)

**失效图 · 艺术品兜底** —— 原图失联时，由馆藏画作顶班并附作品名与提示。

![评论区](docs/img/12-comment-section.webp)

**评论区** —— 首字母铅印头像、层级折叠、字数统计入框；「记住」「回执」盖章式选项与提交反馈见主题「投递凭单」。

![档案馆 · /blog](docs/img/13-archive-page.webp)

**档案馆 · /blog** —— 热门版签与月度字数条状图双栏（悬停柱显示年月 / 字数 / 篇数），下接按年份分组的全量文章年历。

![版签总目 · /tags](docs/img/14-tag-index.webp)

**版签总目 · /tags** —— 一级分类做组、组内按篇数排序的标签索引，标签与计数统一圆角胶囊。
