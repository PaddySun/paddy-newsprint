=== Paddysun Newsprint ===
Contributors: ispaddy
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Tags: blog, one-column, custom-colors, custom-menu, editor-style, block-styles, block-patterns, full-site-editing, style-variations, translation-ready

报纸风格的极简中文博客块主题：Broadside 报纸版面 + Typora Newsprint 阅读节奏。

== Description ==

Paddysun Newsprint 是一款面向中文文字博客的块主题（Block Theme）。首页是完整的报纸版面：工具条、哥特体报头与双耳、卷期/日期版面信息行、三栏头条（简报栏 | 题图压底主稿 | 侧栏）、订阅框与「本期要目」分类网格；文章页保持 Typora Newsprint 的阅读节奏（40em 栏宽、楷体引文、斑马表格、暖纸色板）。

全部模板与模板部件均为区块标记，可在站点编辑器（Site Editor）中直接编辑；色板、字体、字号、间距均由 theme.json 提供，在「样式」面板调整后前台与编辑器同步生效。

内置：KaTeX 公式、Mermaid 图表、代码高亮按需加载；一键复制本文 Markdown；/llms.txt 与 /llms-full.txt 机器可读索引（开关、内容来源与篇数/摘要口径在「外观 → llms.txt 设置」中设置）；JSON-LD BlogPosting。主题自身资产零外部请求。

== Installation ==

1. 后台「外观 → 主题 → 上传主题」上传 zip 并安装。
2. 启用主题。若此前使用经典主题并建有菜单，「主导航」区块会自动沿用已分配到 primary 位置的经典菜单。
3. 「外观 → 编辑器」中可编辑报头双耳文案、订阅框、页脚等全部版面元素。
4. llms.txt 的开关与内容在「外观 → llms.txt 设置」中设置。
5. 若 /llms.txt 返回 404，请到「设置 → 固定链接」点一次「保存更改」刷新重写规则。

== Frequently Asked Questions ==

= 如何关闭 /llms.txt 或 /llms-full.txt？ =

「外观 → llms.txt 设置」页有这些开关。关闭总开关后，/llms.txt 与 /llms-full.txt 一律返回 403（正文提示「llms 索引已由站长关闭」），并停止输出 rel="describedby"；关闭态不缓存，切换立即生效。总开关开启时才会出现 /llms-full.txt 的独立开关。

= llms.txt 的内容可以自己写吗？ =

可以，三种来源任选：自动更新生成（站点名 + 简介 + 按分类的最新文章列表）、部分手动（自动列表不变，只由你填写站点介绍文字）、全部手动（整份内容由你填写，原样输出、不做改写）。全部手动模式建议首行写成「# 站点名」，这是 llms.txt 规范里唯一必填的一级标题；不写也不会被拒绝保存，只在面板给出提示。

= /llms-full.txt 的篇数与摘要如何控制？ =

与「设置 → 阅读」的 Feed 控制同义：可设篇数（1–500，默认 100），并选择输出全文（转换后的 Markdown）或仅摘要（核心摘要口径，与 Feed 摘要同源）。全量响应另有 4 MiB 聚合上限，超出即止并在文末附单篇接口指引。**全量端点默认关闭**，需先勾选「开启 /llms-full.txt 全量正文」；关闭时 `/llms.txt` 也不会再推荐该地址。

= 报头的「第 N 卷 · 第 M 期」和日期从哪来？ =

版面信息行是普通段落，主题输出时对任意段落做令牌替换（不要求特定类名，np-dynamic 只是历史遗留的标注），把 {volume}（当前年份 − 最早文章年份 + 1）、{issue}（已发布文章数）、{date}（今日日期）、{year}（当前年份）、{est}（最早文章年份）替换为实际值。你可以在站点编辑器中修改这些段落的文字，只要保留花括号令牌即可。

= 首页主稿为什么只显示部分段落？ =

首页「主稿」区域的「文章内容」区块带有 np-lead-body 类名，主题会取正文纯文字段落（跳过公式 / 图片 / 引用），最多 10 段且最多 2200 字，先到为准，做首字下沉双栏排版，并附「阅读全文」链接。两档上限可在 inc/block-hooks.php 的 paddysun_ns_lead_body() 里调整。

= 如何调整正文字号与行高？ =

站点编辑器 → 样式 → 排版 → 文本，调整字号与行高即可，前台与编辑器同步。若希望书卷式排版（段首缩进 2em + 两端对齐），在文章模板中选中「文章内容」区块，在「样式」里切换为「书卷式」。

= 出站邮件长什么样？可以换 LOGO 和落款吗？ =

主题给全站出站邮件套一层报纸风信纸（表格布局、全部行内样式、系统衬线字体、600px、零外部资源）：报头（可选 LOGO 方图 → 站名 → 卷期行 → 双规线）、眉题与标题、结构化信息行、页脚落款——邮件里没有按钮构件，动作一律是行内链接。颜色跟随主题调色板（站点编辑器换色 / 切风格变体，邮件随之变化）。报头 LOGO 在「外观 → 邮件」从媒体库选方图（显示为 48×48，取「缩略图」尺寸）；只接受与本站同域名、同协议、同端口的图片，不放行时设置页会显示原因；未选时用站点图标，都没有则退回纯文字站名。收件客户端默认拦截图片，报头不依赖它。纯文本来源的信与主题适配器生成的信都附纯文本降级（保留换行与链接，老客户端可读）；第三方自带的 HTML 信原样放行，不代生成降级。

= 「外观 → 邮件」里能设置什么？ =

邮件外观（调色板色样预览、报头 LOGO、站长邮箱、发件人名称与地址——发件人填了就对全站出站邮件生效，不限于启用 SMTP）、回复通知开关、SMTP（主机 / 端口 / 加密 / 认证 / 用户名 / 密码）、发送记录（最近 20 条出站邮件的结果；无论是否启用 SMTP，出站邮件的成败与原因都记录）与「发送测试邮件」按钮。页面能力为管理员（manage_options）。命令行（wp-cli）下同样受清洗与能力守卫保护：无当前用户时 `wp option update paddysun_ns_mail` 会原样拒写（显示 unchanged、库不变），明文 smtp_pass 不可能裸写入库；运维改配置需 `wp eval 'wp_set_current_user(1); update_option("paddysun_ns_mail", [...])'`。

= 站长邮箱有什么用？ =

「外观 → 邮件」里的选填项。填了以后，所有邮件页脚统一显示「站长邮箱：…」；出站邮件本身没有 Reply-To 时也设为这个地址。留空则页脚显示「本邮件由站点自动发出」。回复通知的 Reply-To 永远是站长邮箱（未填则为发件地址），绝不填回复者的邮箱，避免暴露回复者身份；通知文章作者那封沿用核心行为（Reply-To 为来信人邮箱），但收件人没有评论审核权限时改用站长邮箱、正文也不显示来信人邮箱。

= 回复通知是怎么工作的？ =

评论者在评论区勾选「有人回信时邮件通知我」（游客与登录用户都显示、永不预勾选），之后其评论收到已批准的回复时，收到一封报纸风通知（您的来信 + 对方回信的摘录，各限 500 字 + 「查看完整对话」行内链接）。只通知直接被回复的那条评论的作者；只发一封（取消批准再批准、回收站 / 垃圾站恢复都不会重发）；已知边界：回复先于其父评论被批准的通知不会补发（现实中前台无法对未批准的评论回复，触发面极窄）。邮件带退订链接（逐评论生效；点开先见确认页，点击「确认退订」才会退订）；整体开关在「外观 → 邮件」。通知发到评论时填写的邮箱（登录用户取账号当前邮箱）。

= 内置 SMTP 要注意什么？ =

默认关闭。开启后整站出站邮件（包括密码重置）都走 SMTP，配置错误会让全站邮件发不出——请先用「发送测试邮件」验证。连接超时 10 秒；同一请求内一次 SMTP 发送失败后不再重试，避免评论提交被拖住。不提供关闭证书校验的选项。「发件人」名称与地址填了就对全站出站邮件生效（不限于启用 SMTP）；发件地址留空时，仅在 SMTP 实际接管发信的情况下才回退取 SMTP 用户名（多数服务商要求发件人与认证账号一致）。密码优先用 wp-config 常量 PADDYSUN_NS_SMTP_PASSWORD（完全不进数据库）；否则用 sodium 加密入库，页面不回显、留空即保持不变——服务器缺少 sodium 扩展时会拒绝保存库内密码，并提示改用 wp-config 常量。勾选「启用 SMTP」但主机为空：本次保存不启用 SMTP（其余设置照常保存），页面提示先填主机再开启。已开启且要求认证但密码不可得（未保存或解密失败）：出站邮件实际仍走 PHP mail()，设置页有警告。检测到其他邮件 / SMTP 插件接管时，主题的邮件模板与 SMTP 两层各自自动让位，并在设置页提示。送达率（SPF / DKIM、发件人与认证账号一致）由域名与服务商决定，不在主题控制范围。

= 边缘缓存头的 Last-Modified 覆盖哪些变更？ =

CDN 边缘缓存头的 Last-Modified 验证时间覆盖文章与页面内容、已批准评论与单调内容戳记；附件页与作者显示名的变更不推进验证时间，此类陈旧窗口由 s-maxage=600 的自过期兜底。

= 悬浮栏「随机换一篇」是怎么工作的？ =

三种状态自动选择：WordPress 7.2+ 且核心随机重定向开启（默认）时，直接跳转核心 /random/ 随机端点的查询形态 /?random，主题经 pre_get_posts 把语义移植到核心查询上（只随机已发布文章、跳过密码文、携带当前篇 ID 供排除，避免跳回自己）；WordPress 7.1、或站长用 `add_filter( 'wp_enable_random_content_redirect', '__return_false' )` 关闭了核心随动时，走主题自带的 REST 端点（同样的语义，offset 随机采样）；想在 7.2+ 退回核心默认口径（不排除密码文等），`add_filter( 'paddysun_ns_random_semantics', '__return_false' )` 即可。

= 图片放大镜是什么？ =

文章正文里的块级图片右下角会显示一枚放大镜按钮（桌面端悬停图片时现身，触屏常显），点击弹出页内对话框查看原图：打开即整幅适窗（弹窗随图收缩，小图不放大；大图缩到整幅可见），双击图片在适窗与放大之间切换，放大后视图随鼠标上下左右平移、滚轮以指针处为中心缩放（触屏拖拽平移、双击同义），Esc / 点击背板 / 关闭按钮均可退出；按钮由脚本注入，无 JS 时零残留，打印时隐藏。行内小图（徽章、按钮图等）与渲染尺寸 ≤64px 的图不启用。「外观 → 互动与展示」可整站关闭。

= 外链跳转确认是什么？ =

点击指向其他站点的链接时，先弹出页内确认框（展示完整目标 URL，「继续访问」/「取消」），避免误触离站；按住 Ctrl/Cmd/Shift/Alt 点击、中键、带 download 属性的链接、mailto:/tel:/纯锚点不拦。站内判定含 www / 裸域 / 子域双向匹配；信任域名在「外观 → 互动与展示」的白名单里逐行填写（填 paddysun.top 即覆盖其全部子域）。主题不重写任何链接，爬虫与搜索引擎所见不变；无 JS 时直通（不弹窗）。整站可关。脚本在全前台页面加载（含首页），首页因此不再恒为零脚本；关闭开关后不加载。

= 导出的 Markdown 会带头部信息吗？ =

会。「复制本文 Markdown」按钮与 REST 导出在正文前附一段引用块头部：`> 原文：<文章链接>` 与 `> 简介：<摘要>`（简介即文章的摘要字段，未设摘要的文章不出简介行；与 /llms-full.txt 同链路的输出不受影响）。

= 图片链接怎么设？ =

Markdown 导出会把图片外层的链接一并导出（`[![alt](图片地址)](链接地址)` 形态）。在块编辑器里：选中图片区块 → 区块工具栏的「链接」图标填入目标地址即可；或直接粘贴 `[![替代文字](图片地址)](链接地址)` 形态后核对。历史上因编辑器粘贴丢失链接的旧文，需重新给图片设一次链接（导出保真只保证「设了就导出」）。

= 多行 $$ 公式怎么写才能渲染？ =

直接粘贴的多行 $$ 块（$$、公式行、$$ 各占一行）在转成段落块后会以换行分隔，主题已在渲染前自动把跨换行的公式段合并后交给 KaTeX，旧文章无需重新保存即可自愈。若公式仍显示原文，检查 $$ 是否成对、定界符是否为半角 $$；单行内的 $...$ 行内公式不受影响。

= 隐私 =

本主题不收集任何用户数据；主题自身资产（字体/脚本/样式/图标）零外部请求——pattern 内的友链头像/徽章为站长内容外链，是否替换为本地占位图由站长按发布检查口径决定。

评论回复通知（1.2.0 起）：评论者勾选「有人回信时邮件通知我」后，主题会在该评论的元数据里保存一个订阅标记（布尔值，不含额外个人信息），并在这条评论收到已批准的回复时，向评论时填写的邮箱发一封通知（登录用户发到账号当前邮箱）；通知带退订链接，退订只作用于被回复的那条评论；退订链接本身就是凭证，请勿转发给他人；退订链接点开先见确认页，点击「确认退订」按钮后才生效，邮件客户端安全扫描器的预取只会打开确认页、不会改变订阅状态；整个功能可在「外观 → 邮件」关闭。SMTP 密码若入库则为 sodium 加密存储，也可经 wp-config 常量 PADDYSUN_NS_SMTP_PASSWORD 完全避开数据库；密码不出现在页面、日志与 REST 响应中。

== Upgrade Notice ==

= 1.3.0 =
WordPress 7.2 起区块级自定义 CSS 会应用到子块，含区块自定义 CSS 的旧文章建议抽查显示效果；核心新增 /random/ 随机文章端点默认开启（悬浮栏「随机换一篇」在 7.2+ 自动改走核心端点），如需整体关闭可在站点的 must-use 插件中 `add_filter( 'wp_enable_random_content_redirect', '__return_false' )`。

= 0.10.3 =
官方标准整改：vendor 库随包附未压缩原始文件；检索词转义、检索表单 action、键盘焦点样式等可移植性/无障碍修正。升级后建议清一次缓存。

== Changelog ==

= 1.3.0 =
* 文章互动层：文章点赞（署名行 + 右下悬浮栏，单击可收回；已赞心形实心变红，计数显示在心形旁，千 / 百万以上缩写为 1.1k、1.2m）、分享（Web Share + 复制兜底）、评论点赞、文章页悬浮快捷栏（回主页 / 随机换一篇 / 去读者来信 / 回到顶部，≥1400px 显示），评论区后「同版文章」（/blog 年历清单样式，首个分类最近 3 篇）。
* 修复评论回跳与整页缓存竞态：提交成功后的回跳 URL 增加 np_comment=1，由 EdgeOne 规则将该次请求送源站（配套 docs/edgeone-cache-rules-template.json 通用规则模板）；保留普通文章页整页缓存。
* Last-Modified 验证时间纳入主题 style.css 文件时间：主题部署/升级后浏览器与 CDN 旧页自动失效，无需人工 purge。
* WordPress 7.2 适配：「随机换一篇」在 7.2+ 对接核心 /random/ 端点并经 pre_get_posts 移植主题语义（仅文章、跳过密码文、?np_exclude 排除当前篇），7.1 与关闭核心随动时回退主题 REST 端点；theme.json 显式关闭核心新增的 textShadow 与预设样式；兼容声明 Tested up to 7.2。
* 「随机换一篇」REST 兜底端点弃 ORDER BY RAND()，改两段式 offset 采样（found_posts 计数 + wp_rand 偏移，删除竞态钳位重试、兜底最新一篇），对外契约不变。
* 修复多行公式不渲染：多行 $$ 块粘贴转块后在单段落内以 <br> 分隔，KaTeX 的分隔符配对只在单一文本节点内进行——渲染前先把跨 <br> 的未闭合公式段合并回单一文本节点（找不到闭合定界符则原样保留），部署后旧文免重存自愈。
* Markdown 导出图片链接保真：图片区块「链接到」自定义 URL 时（figure > a > img），导出为 [![alt](图)](链接) 形态，不再丢弃外层链接；行内纯图片链接同口径修复。
* 新增图片放大镜：正文块级图片右下角放大镜按钮，点击弹出原生 dialog 查看原图（打开即适窗、弹窗随图收缩；双击缩放，放大后随鼠标平移，滚轮缩放），「外观 → 互动与展示」可整站关闭。
* 新增外链跳转确认：站外链接左键点击弹页内确认（展示完整目标 URL，可信任域名白名单），脚本在全前台页面加载（含首页），不重写任何链接（SEO 所见不变），无 JS 直通，「外观 → 互动与展示」可整站关闭。
* Markdown 导出头部：REST / 复制按钮输出的 Markdown 前置「> 原文：」「> 简介：」引用块头部（原文链接 + 摘要字段，未设摘要不出简介行），/llms-full.txt 输出不受影响。
* 脚注管线加固：保存后同步脚注定义不再为无定义的引用写出空条目（WXR 导入等「先插文章、后挂元数据」的流程不再被空列表占位）；存量修复（块首「角标 + 冒号」的坏形态定义行）兼容属性顺序与保存管道的斜杠转义，且只还原被正文引用过的定义行；保存时的角标重编号在编辑器 / REST 保存路径生效（此前因斜杠转义从未匹配）。
* JS 资产版本参数全部改用 filemtime（文件变动自动换 URL），弃「改 JS 必须升版本」的手工 cache-buster。

= 1.2.1 =
* 安全加固（外部审计 PR #1，合入时经隔离站实测修正）：mermaid 渲染 SVG 的属性与 <style> 清洗加固——data:/blob:/vbscript: 伪协议与 on* 属性拦截、外链 url() 剥除（内部 url(#id) 引用保留，图表外观不变）；Markdown 导出的链接目标编码 CR/LF/TAB，防导出结构逃逸；List-Unsubscribe 退订 URL 剥 CR/LF，信头注入面收口。
* 修复（外部审计 PR #1）：硬删除文章（wp_delete_post）不触发 save_post，Last-Modified 验证器与索引版本不再推进——已删文章在档案馆/版签索引残留、持较新 If-Modified-Since 的客户端对已删内容拿到误 304（合入时修正了原稿挂 after_delete_post 导致的失效问题）；版签总目多语言路径的标签篇数计入草稿/待审文章，现按发布状态过滤与单语言路径对齐；档案馆/版签总目的 get_term_link 失败（词被并发删除）不再中断整页重建；脚注回链编号状态按文章分区（归档页连续渲染多篇时第二篇起回链失效）；邮件发送记录在选项存在但值为空数组时静默丢条。
* 变更：回复通知在发送失败时回滚「已通知」去重标记——一次性 SMTP 故障（连接失败、请求内熔断）不再让该条通知永久标记为已发；代价是「SMTP 已接受但响应超时」场景回滚后可能重复投递，取舍为可恢复的重复优先于不可恢复的漏发。
* 变更：档案馆/版签总目索引重建加互斥锁（30 秒窗口 + 过期抢占），高并发下未拿到锁的请求回退渲染旧版本缓存，避免同一版本被并发全量重查。
* 未采纳（外部审计建议，隔离站实测后留档）：「声明 text/plain 的信取消整信放行豁免」——核心评论待审/已批准通知的信头即声明 text/plain，取消豁免会使五类核心适配器信被转义为可见源码（默认邮件流回归，实测复现）；「save_post 按状态过滤推进索引版本」——发布后转回草稿的降级不触发任何其他推进事件，过滤会让前台残留已下线内容且条件请求误 304。

= 1.2.0 =
* 新增：一套报纸风出站邮件模板——表格布局、全部行内样式、系统衬线字体、600px 混合宽度（窄屏收缩，修掉旧壳 320px 横向溢出），颜色跟随主题调色板（含风格变体）；报头可选 LOGO 方图（默认站点图标，仅接受与本站同域名、同协议、同端口的图片），页脚统一显示站长邮箱（选填）。纯文本降级改为从核心原始纯文本生成（修掉旧壳 AltBody 被剥成一行的问题）。
* 新增：核心邮件专用适配器（从评论 / 用户对象取数生成版面，不依赖核心语言包；密码重设与新用户两封从核心原文提取操作链接，地址即链接、无按钮构件）——密码重设、新用户注册（用户与管理员）、密码已修改、评论待审（管理员）、新评论已批准（作者），其余账户类与隐私类邮件走通用壳。待审摘录虚线竖条、已刊出实线竖条加纸晕底；「此链接 N 内有效」按实际有效期显示。
* 新增：评论回复通知——评论区「回执」选项（游客与登录用户可见、永不预勾选）勾选后，其评论收到已批准的回复时收到一封通知（「您的来信」楷体淡条 + 「对方回信」墨色实条 + 「查看完整对话」行内链接）；触发器挂 comment_post / transition_comment_status / rest_insert_comment，以唯一评论元去重保证只发一封；退订链接逐评论生效（点开先见确认页，点击「确认退订」才会退订，邮件扫描器预取不会改变订阅状态）、令牌不可伪造；Reply-To 恒为站长邮箱，绝不泄露回复者邮箱。
* 新增：「外观 → 邮件」设置页——调色板色样、报头 LOGO 选图、站长邮箱、发件人、回复通知开关、SMTP（默认关闭；10 秒超时；请求内熔断；密码 wp-config 常量优先否则 sodium 加密入库、页面不回显）、发送记录（最近 20 条）与发送测试邮件按钮。检测到其他邮件 / SMTP 插件接管时自动让位并在页内提示。
* 新增：评论区输入块「投递凭单」——四角裁切角标聚焦时合拢成规线框（纯 CSS）；正文区与三行填写淡灰浅凹（聚焦退回纸面）；「记住」「回执」改为按钮式选项（仍为原生 checkbox，整行可点、点击区 ≥ 44px，核心标记与 id/name/value 不动）；提交钮改「寄出来信」、提交中变「投递中…」并禁用；正文区占位（楷体）、随内容自增高（封顶 60vh）、勾回执未填邮箱的行内提示；登录态排成「寄件人」一行，列表的「编辑」链接仅对有编辑权限的访客显示（1.2.0 让主题样式真正命中核心评论编辑链接区块的输出）。
* 修复：楼中楼层级样式从未生效——原选择器要求内层列表带 .wp-block-comment-template 类而核心输出的内层 ol 没有该类。现一级来信的 3px 规线挪到来信正文上（只陪正文一段），回信串接一条 2px 淡线、左缘对齐、中间不断开；回信之间虚线分隔；二级起字号递减。
* 修复：窄屏（≤600px）评论输入字号提到 16px，避免 iOS Safari 聚焦缩放；填写行单栏、触控区 ≥ 44px。
* 修复：保存时区块规范化规则在真实保存管道全部失配（核心以斜杠转义形态交付内容，旧正则从未命中，mermaid 等代码块的类名曾以畸形形态落库），并修掉外层正则可跨块吞并后续代码块的数据丢失问题（1.1.2 起）。
* 修复：评论者名含裸 & 或 < 时评论订阅源（RSS/Atom）整份 XML 非法——主题层补 comment_author_rss 过滤（核心上游缺转义；按历史实体解码后一次性编码，不双重转义）；Markdown 导出保真修正（mermaid 围栏自适应、行内代码反引号定界符、脚注 id 消毒）；JSON-LD 无缩略图时不再输出非法的 "image": false。
* 安全加固：命令行直接 update 邮件 / 广告位 / llms 选项不再绕过清洗与能力检查（无当前用户时写入被拒，明文 SMTP 密码无法落库）；评论者名含尖括号时作者通知不再因核心 From 头解析失败而静默丢信；「清空发送记录」由 GET 链接改为带 nonce 的 POST 表单；作者通知收件人登记挪到最晚优先级，第三方插件晚追加的收件人同样受隐私守卫保护；评论订阅源不再输出 XML 非法控制字符。
* 修复：档案馆年历在窄屏横向溢出（含 500–1024px 视口同族溢出）；「复制 Markdown」与代码复制按钮改为脚本就绪后才出现（无 JS 不再显示死按钮）；楼中楼折叠不再误中评论正文里的嵌套列表；菜单 / 广告位 / llms.txt / 目录设置的保存纳入 Last-Modified 验证器（升级后边缘缓存即时可见变更）。
* 语言包：重修 30+ 条英文译文转义（邮件主题与正文不再出现字面反斜杠）、llms 设置占位提示换行修复、模板让位提示补译文；第三方资源清单 resource-licenses.json 哈希刷新并标注 1.2.0。
* 新文件：inc/mail-settings.php、inc/mail-smtp.php、inc/comment-notify.php、assets/js/comments-form.js；重构 inc/email-style.php；style.css 评论区一节重写；新增文案全部可译（en_US 译文补齐；报头卷期行并入 gettext 可译串）。

= 1.1.2 =
* 修复热修：文章发布后收到的新评论可能对老访客「不可见」——边缘缓存头的 Last-Modified 此前只取全站 post_modified 最大值，而评论不改写文章行，发文后该值静止不动，条件请求被无限 304，浏览器一直持有发文瞬间的页面快照（换任何文章同理）。现 Last-Modified 纳入「最新已批准评论时间」与单调内容戳记（paddysun_ns_stamp，随发文/评论/词表事件推进、只增不减，防删除导致验证时间回退）；评论入库/状态变更/编辑均推进戳记。
* 新发布 24 小时内的文章，s-maxage 降至 60 秒（新文评论区热流量即时生效），24 小时后恢复 600 秒；paddysun_ns_fresh_window 过滤器可调窗口。
* 选项写入增加 add_option 兜底（个别持久化层 update_option 无法创建不存在的选项）。

= 1.1.1 =
* 修复站点编辑器打开「档案馆」「版签总目」模板时报「区块包含未预料的或无效的内容」：两个索引区块模式的主体输出此前为无区块定界注释的裸 HTML，编辑器解析 pattern 内容时校验失败（前台渲染不受影响）。现主体输出包入 core/html 区块封套，前台输出逐字节不变、编辑器解析合法。
* 主题更新/切换时自动推进索引缓存版本（after_switch_theme），升级后旧格式 transient 立即失效重建，无需等待 10 分钟 TTL。

= 1.1.0 =
* 工程：修复脚本 repair-footnotes.php 移出主题包（保留于仓库 tools/ 目录，wp-cli 用法见文件头注释；1.0.2 包内自带该脚本的旧版用户可继续使用）；打包校验新增同名排除规则防回流。WordPress 官方主题目录要求在本项目中作为工程指引采用（暂不提交目录）；本分发行使 GPL-3.0 选项（DOMPurify 的 Apache-2.0 分支与 GPLv2 不兼容、与 GPLv3 兼容），GPLv2+ 与 GPLv3 双许可原文随包。
* 工程（审计 P3 卫生清理）：全主题唯一非 Yoda 条件改正；广告位与 REST 编码共 5 处闭包钩子改具名函数（可被 remove_filter 移除）；filemtime 增加 paddysun_ns_file_ver 可读守卫（vendor 裁剪缺失时退回版本常量）；两个新 pattern 补 ABSPATH 守卫；评论 label 替换改 preg_replace_callback（译文含 $n/反斜杠不再被当反向引用）；JSON-LD 输出增加 wp_json_encode 失败守卫；边缘缓存层的 REQUEST_METHOD 读取规范化；补 3 处 translators 注释与 PHP_INT_MAX 意图注释；theme.json 为 template-blog / template-tags 补 customTemplates 中文标题并修正 templateParts 缩进；en_US 译文补齐 5 条此前留空的界面文案。
* 修复（审计三重检查后）：索引缓存改固定键 + 值内版本比对（版本推进原地覆盖，不再产生孤儿 transient 行）；save_post 排除修订/自动保存与 post/page 以外类型、词表钩子仅认 category/post_tag（避免写作心跳打穿缓存）；%author% 固定链接结构下年历链接带真实作者段（瘦列补 post_author）；缓存头挂载优先级调至 99（canonical 301 先行，晚决策 DONOTCACHEPAGE 的插件可拦截），已存在 Cache-Control 或 Set-Cookie 时让位不叠加；新增 paddysun_ns_edge_cache / paddysun_ns_multilingual 过滤器与多语言（Polylang/WPML）自动退回 WP API 取数路径；选项/瞬态统一 paddysun_ns_ 前缀；PHP 7.4 兼容（str_contains → strpos）。
* 性能：全主题 CDN 边缘缓存头（inc/cache.php）——对匿名 GET 的公开视图（主页 / 全部归档 / 单篇 / 页面）输出 Cache-Control: public, max-age=0, s-maxage=600, stale-while-revalidate=3600 与 Last-Modified（全站最新内容时间），支持 If-Modified-Since 回 304；登录态、评论者/登录/阅读密码 Cookie、带查询串请求（搜索、replytocom、统计参数）、feed、404、预览、加密内容一律不发缓存头，配合 EdgeOne 等「遵循源站」的 CDN 即可整页缓存。定义 DONOTCACHEPAGE 可整体禁用。
* 性能：「档案馆」「版签总目」整段结果改走 transient 缓存（生产站启用 Redis Object Cache 时存于 Redis），发文/删文/词表增删改即整体失效；「版签总目」从 212 次查询降至冷缓存 8 次、暖缓存 1 次，「档案馆」从 53 次降至冷缓存 15 次、暖缓存 2 次（108 篇 / 177 签实测）。
* 国际化：1.1.0 新增的 23 条可译字符串（含两个区块模式的标题/描述）已重新生成 paddysun-newsprint.pot 并补齐 en_US.po 译文（make-pot → 手改 po → make-mo 可复现链），en_US 站点下档案馆/版签总目已实测输出英文；索引缓存键含 locale，切语言不串页。
* 性能：两索引取数全部批量化——每栏目最新发文一条 GROUP BY（含子分类归并）、年历只取 ID/标题/别名/日期瘦列（不捞正文）、每篇文章标签一条批量 SQL、固定链接用瘦 WP_Post/WP_Term 对象拼装（%category%/%author% 永久链接结构自动回退完整缓存）。
* 新增两个页面模板，均可在站点编辑器「页面 → 模板」中为任意页面指定；版面组件以区块模式提供（blog-archive / tag-index），可在编辑器中直接改版：
* 「Blog 档案馆」（template-blog，建议用于 /blog 页面）：栏目导览（按文章数降序最多 16 个分类的 4 列网格，每卡含篇数与「最近 年-月-日 更新」）+ 热门版签（前 8 个，附指向版签总目的入口）与月度字数条状统计图（近 24 个月，纯 CSS，最新月在最右、整体右对齐，统计行「[站点名] / 从 年-月 到 年-月 / 更新了 X 篇文章 / 共计 Y 字」按「/」分段自适应换行、站点名过长截断省略；悬停柱显示「年-月 · 字数 / 篇数」气泡）双栏 + 年历（按年份分组的全量文章：年份 + 当年篇数 + 编号清单，每条附日期与前三个标签；年份区块使用 content-visibility 原生懒渲染）。档案馆内分割线统一用单横线；无标题文章兜底显示「无题」。
* 「版签总目」（template-tags，建议用于 /tags 页面）：统计行（标签总数 + 覆盖篇数）+ 以一级分类为分组的标签清单，组内按篇数降序、行内排布；不属于任何栏目的标签归入「散签」，默认「未分类」不作为分组。分组标题保留双实线，与档案馆的单横线区分。
* 版签与其计数全局统一半透明圆角矩形底（档案馆与版签总目一致）；移动端 / 平板 / 桌面端响应式适配（栏目网格 4→3→2→1 列并随之展示 16→12→8→6 个，月度字数图随宽度从最老月份起收窄 24→18→12→8 根，双栏窄屏叠放，年历清单窄屏换行）。

= 1.0.2 =
* 修复脚注（引用）两个线上问题：①定义行此前只识别「独立段落」形态，写在列表项里的 `- [^id]: 文字` 定义不被识别——定义不进文末列表（只剩空序号）、定义行标签还被误转成重复角标、定义文字以普通文本游离在正文中；每次重新粘贴还会继续叠加（无限增殖）。现支持段落 / 列表项 / 裸段落三种定义形态，定义标签不再误转角标，提取后的空列表一并清理。②早前版本已受损的文章（重复角标 + 游离定义文字）无需手工修复：再次保存时按「块首角标 + 冒号」特征自动还原为定义行并提取。代码块内的 `[^x]` 字面量仍保持不动；正文引用后紧跟半角冒号的写法现保持字面可见（不再转角标，属极端写法的文档化取舍）。
* 修复 shields.io 徽章等行内小图排版：插在段落/列表文字中间的图片此前被主题的全局插图规则强制块级化（独占一行、与文字基线错位、无法并排、间距异常）。现段落与列表内的图片保持行内排版（垂直居中、原始大小、并排自然），独立图块（图片区块 figure）仍走原有插图协议（块级、居中、图注）。
* 受损存量文的修复口径：升级后把受损文章各保存一次即可自动修复；文末列表缺失但角标完好的文章，配合「原文 MD」可由随仓修复脚本重建 meta（见发布说明）。

= 1.0.1 =
* 国际化达标（按 WordPress.org 主题评审 i18n 要求）：全部用户可见 PHP 文本挂入 `paddysun-newsprint` 文本域；随包附 `languages/paddysun-newsprint.pot` 模板与英文翻译包（en_US.po/.mo），英文站点（含「外观 → llms.txt 设置」「外观 → 广告位」两个后台设置页）开箱即英文；HTML 模板静态文本按评审「temporary exception」口径保留。
* 修复 llms.txt 分类归组：改按分类 slug 判定「未分类」（原按显示名比对，在分类被改名或多语言站点上失效，英文默认分类名会直接成为 llms.txt 的组标题）。
* 修复广告位设置页媒体框标题未包翻译函数的问题。
* 截图同尺寸压缩（1200×900，712KB → 219KB）；style.css 头部补 `Domain Path: /languages`。
* llms.txt 全文模式的手动提示、按钮墙 alt、文章头日期格式等此前硬编码文本全部改为可翻译。

= 1.0.0 =
* 修复首页文章卡片正文缺失：正文为单个 HTML 块（手工 HTML 粘贴形态）时，首页侧栏摘要回退到经典段落提取，沿用侧栏既有预算（8 段/1400 字）与剔除规则；主稿槽、简报槽、单篇页输出不变。
* 新增广告位（外观 → 广告位）：首页横幅、文章页侧栏（桌面端专属，随悬浮目录）、文章页「读者来信」上方三处槽位；占位框按桌面端/平板端/手机端分别配置（媒体库选图、每端独立开关与独立跳转链接，框内自动拉伸、超出比例裁切）；文章页侧栏与悬浮目录同右缘对齐，悬浮目录默认收起。
* 广告代码按受信管理员内容原样输出（仅 manage_options 可写、去 NUL、64KB 上限、不过标记清洗）；失效清理（容器内脚本出错或联盟状态标记显示未填充）按后台配置换回占位图或整块不输出；llms / REST / Feed / JSON-LD 不读取广告配置；首页零 JS 基线在占位态成立，填入代码后由该代码引入脚本。
* 新增朴素默认邮件样式：出站邮件自动套用表格布局、全行内样式的默认壳并附纯文本降级；探测到其他邮件模板/重写类插件时整体让位；无定制界面、无设置项。

= 0.10.13 =
* 新增 llms 设置页（外观 → llms.txt 设置）：可开关 /llms.txt，总开关开启时才出现 /llms-full.txt 的独立开关；关闭后两个端点均返回 403 且不缓存。
* llms.txt 内容三种来源：自动更新生成 / 部分手动（可编辑站点介绍文字）/ 全部手动（原样输出，不改写）；两个文本框按所选模式出现，带中英双语格式提示，切换模式不丢已填内容。
* /llms-full.txt 参照 Feed 控制：可设篇数（1–500，默认 100），并可选全文或仅摘要（核心摘要口径，与 Feed 同源）；4 MiB 聚合预算不变。
* 按 llms.txt v2 惯例广播 rel="describedby"（HTML `<link>` 与 HTTP `Link` 响应头，type 为 text/plain）。
* **全量正文默认关闭**：`/llms-full.txt` 装好后先返回 403，需到设置页勾选「开启 /llms-full.txt 全量正文」。这是相对 0.10.12 的**有意变更**（0.10.12 默认直接输出全文）；`/llms.txt` 默认保持开启，其自动内容不再推荐已关闭的全量地址。
* 除全量开关外，其余默认值与 0.10.12 一致；把设置调成「索引开 + 全量开 + 自动 + 100 篇 + 全文」后，两个端点输出与 0.10.12 逐字节相同。

= 0.10.12 =
* 公开源码补丁候选：报头长标题允许收缩与断行，长表头自然换行，手机页脚状态居中、备案分组及静态状态点优化。
* 修正公开作者/主题链接和七组 Met 馆藏配对；内置回退图片相对于主题 URI 解析，兼容子目录安装。按钮示例链接改为本站首页。
* 简报摘要按最多64个汉字/词单位及192个字符双重预算限制，避免英文站点语言下中文或中英混排摘要过长；只影响渲染，不修改存档正文与摘要。统一两种阅读入口字体。取消回退作品介绍外链，保留作品名与资源来源记录。
* 连续超长拉丁词仅在报头采用局部字号，保留完整站名和普通标题排印；公开预览图采用站长已验收的 1200×900 PNG。
* SEO/schema、Markdown 存档与 REST、llms 保留并回归；本轮仅自主分发，WordPress.org 不在范围。候选分发仍须完成许可、兼容性、独立视觉与发布检查。

= 0.10.11 =
* maintenance-notice 通用化为「提醒确认弹窗」，保留旧 slug。编辑器改用普通核心标题/段落/按钮区块，前台渲染后才包装 dialog 并按需加载脚本；后台/REST/Feed 不增强。补部件元数据、初始化防重、showModal 异常保护及旧 dialog 兼容；不自动覆盖数据库定制内容。

= 0.10.10 =
* 手机端（≤760px）隐藏完整报头中的站点副标题、日期与星期、刊训；不保留空位。桌面和平板继续显示，卷期、站点名称、检索与RSS入口不受影响。

= 0.10.9 =
* 页首「检索本刊」与「RSS 订阅」工具组固定在网格最后一列并右对齐；移除窄屏对该组的强制居中规则，其他报头内容保持原有对齐方式。

= 0.10.8 =
* 修复桌面端右栏长文撑高首页三栏网格的问题：整个三栏区域统一为820px，网格行设为minmax(0, 1fr)，各栏可收缩且裁切溢出；中栏「阅读全文」与右栏阅读入口不收缩。手机和平板保持原有自然高度。

= 0.10.7 =
* 页脚备案号与服务状态改为占位内容，三个链接均设为 #，不再包含真实备案编号和监测服务地址；发布构建直接沿用占位页脚。

= 0.10.6 =
* 桌面端长读栏总高度限制为 820px，包含题头、正文与「阅读全文」；正文收缩裁切，阅读入口在限高范围内保留。手机和平板不变。screenshot.png 替换为站长提供的 0.10.x首页.png 原图。

= 0.10.5 =
* 站长反馈二轮（0.10.5）：「近期文章」板块与「徽章墙」pattern 整体删除（相关死代码/样式/构建规则同步清理）；桌面端三栏高度硬限制（主稿正文钳制 820px，CSS 变量可调，仅 ≥1025px 生效）；失效作品替换排除小图（≤64px，links 页失联友链小图不再破坏版面）；折叠按钮改为悬浮在内容内部底部（图片上方内缘），展开态回归文档流；悬浮目录毛玻璃维持现状。

= 0.10.4 =
* 站长测试日反馈修复轮（13 项）：无题图卡片空占位题花移除、卡片行等高间距恒定；置顶文不再重复出现（主稿只取置顶、简报侧栏偏移补偿，WP 预置顶两篇问题实测修复）；右栏关闭题图显示；单篇文章页补特色题图区块（此前模板从未放题图）；失效政策扩展到视频（video 失效换作品图+提示，5188 实测）；长图纳入折叠、折叠按钮改「展开」半透明毛玻璃小签；友情链接模板/友链网格 pattern 整体移除；关于页人物版式删徽章节；宽表横向滚动条纸墨主题化；悬浮目录毛玻璃强化（48% 实度+blur16+saturate）；首页导航→三栏间距减半。links-test 页已删（post 90）；about-test 徽章不显示根因=SVG 无内在尺寸在 flex 收缩为 0（徽章节已移除）。

= 0.10.3 =
* E0 官方标准整改：vendor 三库随包附未压缩原始文件（官方 required「压缩文件须附原始文件」，哈希入台账）；检索词双重转义修正（含 & 的检索词不再显示 &amp;）；报头检索表单 action 重写为 home_url（子目录安装可移植）；检索输入框恢复键盘焦点描边（去除 outline:none 对全局 focus-visible 的压制）；links-grid 引言包 gettext；readme.txt 补 Upgrade Notice 小节。E0 审查报告 docs/audit-official-standards.md（56 条核对表，P1×0）。

= 0.10.2 =
* 审查修复轮（C/D 双审查 42 项发现裁决）：mermaid 清洗失败分支补派发事件（时序契约全分支成立）；维护公告会话去重按注释意图补实现（sessionStorage）；首页侧栏摘要段落级剔除行内图/代码；失效图清单过滤器移到校验前（注入来源不再绕过 scheme 白名单）+ parse_url false 防御；悬浮目录跳过非法百分号转义锚点；导出表格 thead 回退去重；save_post 修订版排除（MD 存档/目录形态）；目录注入 postId 守卫激活（过滤器 3 参）；复制 MD 守卫分支合并；注释与行为对齐 13 项（Feed 口径统一、preload 字体正名、README 过时表述、零外部请求口径收窄等）；漏洞台账 VR-001/004/005 推进为版本已识别。

= 0.10.1 =
* 发布整备 R1：失效图清单 URL 校验拒绝协议相对 URL（//host/…），scheme 须显式 http/https 或站点相对路径（附单测）；替换脚本显式排除首页（含静态页形态），守住首页 0 JS；折叠用户标记 data-np-fold-user 语义修正（展开置位/收起撤销）；mermaid 失败回退容器纳入折叠扫描并双侧注释事件时序契约（附单测）；functions.php 缩进还原。

= 0.10.0 =
* 首页文章栏（H1）：近期文章查询去固定 offset，新增 np-cards-follow 去重协议——offset 归零并排除上方实际已展示的文章（作用域仅前台首页渲染，不污染 REST/编辑器）；保留分类、作者、排序、手动 exclude 等原条件；置顶文不前插也不消失。空结果给诚实空态。
* 首页卡片（H2/H3/H4）：卡片边框/背景 hover 与 focus-within 反馈（无位移缩放）；无题图卡片服务端输出中性题花占位（零 JS，点击仍去文章）；卡片流新增「更多文章」出口（单分类筛选指向该分类归档，或指向设置→阅读的文章页；无可验证入口时不渲染死链）。
* 长内容折叠（U2）：超高代码块（>480px 折为 320px）与超高 Mermaid（>70vh 折为 45vh）默认限高预览，原生按钮展开/收起（aria-expanded/aria-controls）；Mermaid 渲染成功后测量、渲染前不隐藏；复制取全文，无 JS 全文可读，打印自动展开；超宽内容仍横向滚动。
* 展示统一（U1/U3/U4/U5/U6）：表头背景改透明、墨字、粗规线区隔；悬浮目录更通透（纸面混色 62%、blur 10px）并主题化滚动条（无 backdrop-filter 时恢复高实度纸底）；评论字段常驻标签「显示名称/邮箱/网站」，必填星标随 require_name_email 设置；新增 .np-inline-figure 插图容器协议（显式包裹才居中）；各处分类组件统一 accent 深红。
* 失效图片作品替换机制（U7 D-a）：assets/artwork-fallbacks.json 配对清单（图片+介绍URL+替代文字），正文图片加载失败按图随机选一组替换、页面内稳定、二次失败降级文字；首页保持 0 JS；正式素材录入后自动生效。
* 失效图片作品替换正式素材接入（U7 D-b）：随包归档 7 张 Met 开放获取藏画占位图（assets/img/fallback/，公有领域 CC0 + 站长自制告示章），正式清单 7 组「图片＋Met 馆藏页介绍链接＋替代文字」固定配对录入 assets/artwork-fallbacks.json；Met 馆藏页 objectID 经开放获取 API 逐件核实。首页仍保持 0 JS。
* 登录页视觉适配（U9）：login_enqueue_scripts 加载独立 login.css（纸色/墨色/直角规线/focus 语言），覆盖登录/找回/重置/注册表单，认证逻辑零变更。

= 0.9.3 =
* 修复 Mermaid SVG 清洗误杀：清洗层原用严格 image/svg+xml 解析，Mermaid 产出的 SVG 内嵌 foreignObject/&nbsp; 等非 XML 合法构造时 parsererror，正常流程图被误判失败回退（archives/32 实测）。改用 text/html 解析（容错且 DOMParser 不执行脚本），结构化清理规则不变（script 移除 / on* 与 javascript: 属性剥离）。
* 代码块注释颜色统一为深灰（站长裁决）：.hljs-comment/.hljs-quote 由 ink-ghost 浅灰改为 ink-muted，与字符串/文档串一致，Bash # 注释不再不可读。
* 版本号随 JS cache-buster 同步升级。

= 0.9.2 =
* 修复 Mermaid 白名单回归：第三轮把「源码关键词」与 parse() 返回的 diagramType 两套命名空间混用，flowchart TD/graph/sequenceDiagram/classDiagram/stateDiagram 等正常图表被误拦不渲染。现预检匹配源码关键词（含 -v2 变体）、终判对 diagramType 做 -vN 归一化，两者清单分离；允许集合不变（flowchart/sequence/class/state/er/mindmap/pie）。
* 版本号随 JS cache-buster 同步升级（同版本下修改脚本会让已缓存访客拿不到新代码）。

= 0.9.1 =
* 安全加固（站长九项裁决落地）：密码文章一律排除 REST Markdown、llms.txt、首页摘要与 SEO 输出；非公开内容 REST 统一 404 不区分登录态。
* 新增单篇「允许公开复制与导出」开关（原文 MD 存档框内，默认开）；关闭后 REST/llms-full 跳过该篇，前台复制按钮不加载。
* JSON-LD 输出加 JSON_HEX_* 全套标志，杜绝 script 容器闭合序列逃逸。
* Mermaid 升级 11.12.0 → 11.16.1（公告修复底线），securityLevel 固定 strict，图表类型白名单（gantt/xychart/radar/architecture 等高风险高消耗图种直接回退源码显示）。
* HTML→MD 转换器加输入 512KB 预算；导出单篇 256KB 上限，超限段落边界截断并标注；正文超限降级为摘要；libxml/postId 上下文恢复调用前值。
* REST Markdown 与 llms.txt 公共响应加 Cache-Control（max-age=300 + s-maxage=300 + stale-while-revalidate=60），purge 口径见站长手册。
* 新增「维护公告」模板 part + 条件弹窗脚本：part 未挂载时零 JS 加载，维护窗口操作见站长手册。
* 仓库历史已清理运行配置文件（备份 bundle 存仓库外），配置不再跟踪。

= 0.9.0 =
* SEO 输出让位 Slim SEO/Yoast：插件在场时主题 meta description 与 BlogPosting JSON-LD 整体退出，并提供 `paddysun_ns_seo_active` 过滤器。
* 完成 baby-wp-comment-filter 联合复验；其前台资源与报纸化评论表单共存，无需插件侧 CSS 改动。
* 增补阶段五插件配置、安全自查与矩阵记录。

= 0.8.4 =
* 头版三栏底对齐（站长裁决）：主稿/侧栏正文 flex 吃满栏高，超出高度逐行隐藏（多栏定高下整行转入溢出栏被裁，无半行截断）；「阅读全文 →」与「读这篇文章 →」锚到各自栏底，同一高度。窄屏单列机制自然失效不裁字。
* 主稿预算 12 段 → 10 段（站长裁决；2200 字上限不变）。

= 0.8.3 =
* 首页主稿限长改双条件预算（站长裁决）：纯文字段落 12 段 / 2200 字先到为准——与侧栏（8 段 / 1400 字）同机制对称；长文足以填满头版双栏、三栏高度更平衡，短文不超发。此前固定前 4 段，长文时主稿栏偏短。

= 0.8.2 =
* 图片懒加载兜底重构：旧逻辑「整段内容只要有一处 loading= 就全部跳过」导致混合内容页（如含 iframe 懒加载标记或媒体库图片的徽章墙）外站图片悉数变立即加载。现改为逐张判定——沿用核心首屏阈值（前 3 张保护 LCP），其后缺 loading 的逐张补 lazy；feed 输出保持旧行为不变（Feed 政策）。

= 0.8.1 =
* 站长复验整改（三项）：① pattern 图片区块编辑器报「无效内容」——外站图片区块改为编辑器规范序列化（img 仅 src/alt，尺寸由主题 CSS 锁定，懒加载由前台过滤层注入），links/about 页编辑器警告清零；② 页脚备案行改版——备案号靠左、服务状态（8px 绿灯呼吸动画）靠右同处一行，窄屏自动换行；③ 修复长评论把 flex 行挤爆导致首字母头像被压至 10px（头像不参与收缩，正文允许收窄换行）。

= 0.8.0 =
* 站点收编（阶段四）：新增「友情链接页」「关于页」两个自定义页面模板（theme.json customTemplates，opt-in 不影响既有页面）。
* patterns 三枚进 links 页：友链网格（直角卡片墙，含失联标记）、88×31 按钮墙（尺寸锁定 + pixelated + 供他站复制的 HTML 片段）、徽章墙（grid 等高小网格 / banner 宽幅统计卡两形态严格分开）。
* patterns 一枚进 about 页：人物版式（media-text 简介 + 时间线 + 三枚宽幅徽章 banner 落位）。
* 页脚备案行：ICP + 公安备案链接整行居中，全端展示（打印样式随页脚整体隐藏）。
* 版面增量样式：栏目页版式（np-links / np-about）、1px 缝隙卡片墙、徽章两形态、时间线规线。
* 站长后台手册：docs/stage4-owner-guide.md（速查单页，六场景）。

= 0.7.3 =
* 站长复验整改：报头工具条去掉 llms.txt 文字链接（在检索/RSS 图标旁突兀；页脚保留）；悬浮目录透明度 86%→78% + 磨砂 5→6px，加重半透明可感知度。

= 0.7.2 =
* 目录（站长裁决）：列表去除序号（正文区 ol decimal 此前透过特异性打到目录上）；目录盒/悬浮目录均新增「收起/拉出」原生开关（details/summary，零新 JS，键盘可达读屏可播报）；链接配色反转——未选中深灰（ink-faded）、当前章红色加粗（悬浮形态），hover 仍红。

= 0.7.1 =
* 悬浮目录（站长裁决）：下滚一屏（scrollY ≥ 视口高）后才浮现、回顶即隐（150ms 令牌过渡；armed 类渐进增强，无 JS 时目录保持常显）；背景改半透明纸底（86%）+ 轻磨砂 + 1px 淡规线，正文从目录底下滚过时透出。

= 0.7.0 =
* 动效令牌：全站交互反馈统一 150ms cubic-bezier(0.4,0,0.2,1)（theme.json custom.np，样式面板联动含编辑器）；回装既有交互（toast/检索/折叠/复制/宽表/工具条/标签）并新增检索弹层 3px 淡入入场；prefers-reduced-motion 全局归零继续覆盖。
* 按钮图标化：报头「检索」（放大镜）、报头/页脚 RSS（广播符号）、代码块「复制」（copy 图标）改用 Phosphor Icons（MIT）内联 SVG，currentColor 随宿主变色；均带等价中文 aria-label，图标 aria-hidden。
* 评论展示优化（吸收 geedea 调研方案）：一级评论条目分隔线 + hover 淡纸纹背景；子层级虚线分隔；作者评论署名后缀描边小徽「作者」（render_block 过滤器）；回复/编辑链接 hover 淡红晕底；表单 focus 红晕增强。
* 修复：0.5.0 起第 3 条以上一级评论被误折进「展开N条来信」——折叠现仅作用于回复串，一级评论永不折叠。

= 0.6.1 =
* Feed 输出：主题完全放弃控制（移除 rss_use_excerpt 强制全文过滤器），全文/摘要全由系统「设置 → 阅读」生成；订阅框文案同步调整。
* 清理本地阶段测试数据（测试文章/评论）；阶段三交接文档 docs/stage3-handoff.md。

= 0.6.0 =
* 站长人工测试反馈修复：首页恢复「本期要目」分类网格、卡片流后移为「近期文章」栏目；简报/卡片摘要加长至 64 字；随笔侧栏绑定随笔分类并限长（8 段/1400 字）；工具条恢复单行（检索弹层移入合法容器，站点编辑器「无效内容」警告消除）；表格表头不折行、移动端宽表自动收起测量修正；脚注角标显示序号（多处引用同号、回链跳首个引用位）；mermaid 渲染双保险（保存规则放宽 + 渲染层补类）。
* 新增文章级「目录形态」侧栏选项（悬浮默认/目录盒/无，位于「原文 MD」框下方）；单篇文章模板默认悬浮目录。
* 修复：摘要跳公式过滤器的 preg_replace 回调误用；llms.txt 空标题文章兜底。

= 0.4.0 =
* 首页：「本期要目」改为近期文章卡片流（题图懒加载、三栏、卡片高度随摘要、移动端摘要 5 行上限）；简报栏层级拉开、摘要加长并跳过未渲染公式段；移动端主稿（长读）置顶；随笔侧栏展示全量正文（剔除表格/代码/图/公式）。
* 文章页：目录三形态（头部 / 右侧悬浮滚动跟随 / 关闭，站点编辑器内切换）；表格列宽内容自适应 + 移动端宽表自动收起；代码块右上角一键复制；报头「检索」弹出输入层。
* 评论：本地 SVG 首字母头像（替代被墙的 gravatar，零外部请求）；表单报纸化；子回复 >2 折叠展开；层级视觉递减。
* Markdown 协同：[^id] 脚注与 core/footnotes 互转（粘贴即角标+文末配对清单；复制 MD / REST / llms-full 往返保留脚注形态）。
* AI 浏览：llms.txt 按分类分组附更新时间；JSON-LD 增 keywords/articleSection/wordCount/publisher。
* 修复：render_block_* 过滤器三参签名（检索页标题此前未生效）。

= 0.3.1 =
* 站长人工测试反馈修复：三线表（墨底反白表头）、目录去编号收紧、正文内版面区块的圆点与目录污染、链接悬停保持深红、图片默认居中、双规线分隔线加粗、代码高亮灰阶分级、复制按钮移至署名行（浅色「复制 MD」）、要目标题省略、REST 中文原样输出。
* 区块标记归一化扩展：有序列表补 ordered 属性、无语言 mermaid 代码块按首行关键字补类、平铺列表升级 list-item 形态（编辑器「无效内容」警告清零）。
* 动态令牌不再要求 np-dynamic 类，任意段落可用 {year}/{site} 等。

= 0.3.0 =
* 转换为完整块主题：templates/、parts/、patterns/ 全部区块化，支持站点编辑器。
* theme.json 升级为 v3：色板、自托管字体（fontFace）、字号/间距阶梯、元素与核心区块样式、样式变体。
* Customizer「排印」面板迁移为 theme.json 排版 + 「书卷式」区块样式。
* 对齐主题审核手册 required 项：不再移除非展示性 hooks；补充 readme.txt。

= 0.2.1 =
* 中文排印优化（clreq）；修复文章页排印缺失包装。

= 0.2.0 =
* Broadside 报纸版面全量移植；Newsprint 文章体验。

== Resources ==

字体（均为 SIL Open Font License 1.1，见 assets/fonts/LICENSE-OFL.txt）：
* Source Serif 4 — © Adobe Systems Incorporated, OFL 1.1, https://github.com/adobe-fonts/source-serif
* Libre Caslon Display — © Pablo Impallari, OFL 1.1, https://github.com/impallari/Libre-Caslon
* UnifrakturMaguntia — © j. 'mach' wust, Peter Wiegel, OFL 1.1, http://unifraktur.sourceforge.net/

图标（内联 SVG，随模板直出，零额外请求）：
* Phosphor Icons — Copyright (c) 2020-2024 Phosphor Icons, MIT License, https://github.com/phosphor-icons/core
  检索放大镜 / RSS 广播 / 复制来自站长提供的 regular SVG 集合；仅移除透明画布矩形并增加嵌入/可访问性属性，其余图形与来源一致。实际使用位置为 parts/header.html、parts/footer.html、inc/block-hooks.php。完整来源许可见 assets/vendor/licenses/Phosphor-Icons-LICENSE.txt；不凭目录推定具体上游发布标签。

第三方脚本库（随主题打包，零外部请求；压缩制品与未压缩文件同时随包）：
完整通知位于 assets/vendor/licenses/；逐文件SHA-256、组件版本、实际路径和许可范围见 assets/resource-licenses.json。Mermaid 外层59个包版本、parser内嵌12个版本及roughjs下层4个精确锁定版本通知分别保留；roughjs下层按完整原文去重为3份通知，构建工具不随主题分发。四个主题字体已与公开分发来源逐字节核对一致。这不豁免清单中明确列出的特定权利链和组合分发路线待核事项。KaTeX字体采用OFL-1.1，版权/RFN见 assets/vendor/licenses/KaTeX-FONTS-NOTICE.txt 和 assets/fonts/LICENSE-OFL.txt，不以脚本MIT覆盖字体许可。本次分发保留GPL-2.0-or-later声明并行使GPLv3选项，DOMPurify采用Apache-2.0分支并保留双许可全文；详DISTRIBUTION-LICENSE.md与LICENSE-GPL-3.0.txt。points-on-curve 0.2.0按上游完整包MIT许可分发，flatness适配来源 https://seant23.wordpress.com/2010/11/12/offset-bezier-curves/ 保留说明，不另行改写其许可。
* KaTeX 0.16.22 — © Khan Academy, MIT License, https://github.com/KaTeX/KaTeX
  制品 assets/vendor/katex/katex.min.js — sha256 e8d885505949f3a5f4abdd5dd0d53696bd1371ad26ffbf4f310dcd77c8cdae89
* Mermaid 11.16.1 — © Knut Sveidqvist, MIT License, https://github.com/mermaid-js/mermaid
  来源 cdn.jsdelivr.net/npm/mermaid@11.16.1/dist/mermaid.min.js（0.9.1 安全升级，GHSA 十公告修复底线）
  制品 assets/vendor/mermaid/mermaid.min.js — sha256 18327bef70d96fb505fe7287d9f6a7362ebf07ff6576ddfaffb1a06f3e1a2954
* highlight.js 11.11.1 — © Ivan Sagalaev, BSD-3-Clause License, https://github.com/highlightjs/highlight.js
  制品 assets/vendor/highlight/highlight.min.js — sha256 c4a399dd6f488bc97a3546e3476747b3e714c99c57b9473154c6fb8d259b9381

图片：
* screenshot.png — 站长提供并授权缩放的公开主题预览图，PNG 1200×900；站长已确认后台主题预览正常。采用已验收公开文件，不在安装时导入私人媒体。
* assets/img/about-placeholder.svg — 主题作者自制，GPLv2 or later
* assets/img/fallback/fallback-*.webp — 失效图片替换图：底图取自 The Metropolitan Museum of Art Open Access（CC0 公有领域）；2026-09-14 经官方 collection API 逐件复核 isPublicDomain=true。告示章由主题作者自制，GPLv2 or later。图片随包提供，前端不显示作品介绍链接；下列馆藏地址仅作为资源来源记录。
  fallback-qian-xuan.webp — Qian Xuan, Wang Xizhi watching geese, ca. 1295; DP273822.jpg; https://www.metmuseum.org/art/collection/search/40081
  fallback-chen-hongshou.webp — Chen Hongshou, Miscellaneous Studies, one leaf dated 1619; DP157285.jpg; https://www.metmuseum.org/art/collection/search/37395
  fallback-bada-shanren.webp — Bada Shanren (Zhu Da), Birds in a lotus pond, ca. 1690; DP205836_CRD.jpg; https://www.metmuseum.org/art/collection/search/49143
  fallback-ren-yi.webp — Ren Yi (Ren Bonian), Animals, Flowers and Birds, 19th century; DP161418.jpg; https://www.metmuseum.org/art/collection/search/36170
  fallback-raven.webp — Allen & Ginter, Raven, Birds of America series (N4), 1888; DP828738.jpg; https://www.metmuseum.org/art/collection/search/406647
  fallback-crow.webp — Allen & Ginter, Crow, Birds of America series (N4), 1888; DP828750.jpg; https://www.metmuseum.org/art/collection/search/406660
  fallback-eastern-shore.webp — The Eastern Shore, after Winslow Homer, published by Louis Prang & Co., 1896; DP875985.jpg; https://www.metmuseum.org/art/collection/search/348605

88×31 按钮生成算法（GIF 不随主题包分发——站长经媒体库自行上传管理，此处记录按钮生成脚本的借鉴来源与许可边界）：
* clouds — 深度移植自 Shadertoy「up in the cloud sea」© mdb (2021)，CC BY-NC-SA 3.0，https://www.shadertoy.com/view/Ndc3zl（算法结构与参数体系同构，跨媒介重写；保持非商业用途）
* fire — 深度移植自 OpenProcessing「Flame (fork)」© Kazoops，CC BY-NC-SA，https://openprocessing.org/sketch/2727322（粒子行为模型对应，渲染管线独立实现；保持非商业用途）
* dynamic / cyberpunk — 概念借鉴（流场粒子 / CRT 坏信号均为通用技法），实现完全独立，无署名义务
* 详细评级与出处：主题开发仓库 ass/paddy-88x31-button/REFERENCES.md
