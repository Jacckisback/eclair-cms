<p align="center">
  <a href="README.md">Français</a> · <a href="README.en.md">English</a> · <a href="README.es.md">Español</a> · <a href="README.de.md">Deutsch</a> · <a href="README.it.md">Italiano</a> · <a href="README.pt-BR.md">Português</a> · <b>简体中文</b>
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/zh-CN/banner-dark.webp">
    <img src="docs/images/zh-CN/banner-light.webp" alt="Éclair CMS：超轻量、超快速的 CMS，为 Google 和 AI 而生" width="100%">
  </picture>
</p>

<p align="center">
  <a href="https://github.com/Jacckisback/eclair-cms/raw/main/dist/eclair-cms-2.6.0.zip"><img src="https://img.shields.io/badge/download-v2.6.0-5b3cbc?style=for-the-badge" alt="下载 Éclair 2.6.0"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.1 及以上">
  <img src="https://img.shields.io/badge/Lighthouse-100-0cce6b?style=for-the-badge&logo=lighthouse&logoColor=white" alt="Lighthouse 100">
  <img src="https://img.shields.io/badge/database-none-14122b?style=for-the-badge" alt="无需数据库">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-AGPL--3.0-22c55e?style=for-the-badge" alt="AGPL-3.0 许可证"></a>
</p>

<h3 align="center">3 分钟搭建专业网站，任何虚拟主机都能用。<br>无需数据库，无需插件，无需维护。</h3>

<p align="center">
  <a href="#3-分钟完成安装"><b>安装</b></a> ·
  <a href="#为什么选择-éclair"><b>为什么选择 Éclair</b></a> ·
  <a href="#ai-助手提需求审阅发布"><b>AI 助手</b></a> ·
  <a href="#claude-与-chatgpt用你的订阅"><b>Claude 与 ChatGPT</b></a> ·
  <a href="#艺术风格让你的网站与众不同"><b>艺术风格</b></a> ·
  <a href="#主题与商店"><b>主题与商店</b></a> ·
  <a href="#界面预览"><b>界面预览</b></a> ·
  <a href="#安全"><b>安全</b></a> ·
  <a href="docs/GUIDE.zh-CN.md"><b>完整指南</b></a>
</p>

<br>

<p align="center">
  <img src="docs/images/zh-CN/showcase.webp" alt="Éclair 编辑器，SEO 与 GEO 分析均为 100 分，以及在手机上显示的已发布文章" width="100%">
</p>

## 为什么选择 Éclair

WordPress 无所不能，但它需要数据库，需要插件来做 SEO、安全和缓存……还要没完没了地更新。Éclair 把核心功能装进一个**约 1 MB** 的 CMS，专为自由职业者、手艺人和小企业打造。

<table>
  <tr>
    <td width="33%" valign="top">
      <h3>⚡ 超快速</h3>
      每个页面都从静态缓存直接输出，无需加载应用：Lighthouse <b>100/100</b>，服务器响应时间 <b>0.7 ms</b>（本地实测）。
    </td>
    <td width="33%" valign="top">
      <h3>🔎 内置 SEO</h3>
      结构化数据、站点地图、重定向、Google 搜索预览，编辑器内还有<b>实时 SEO 评分</b>，不需要任何插件。
    </td>
    <td width="33%" valign="top">
      <h3>🤖 为 AI 做好准备</h3>
      <code>llms.txt</code>、每个页面的 Markdown 版本、针对 30 个 AI 爬虫的规则，以及帮助你被 ChatGPT、Perplexity 或 Gemini 引用的 <b>GEO 评分</b>。
    </td>
  </tr>
  <tr>
    <td width="33%" valign="top">
      <h3>🛡️ 默认安全</h3>
      双重认证、<b>通行密钥</b>（Passkey）、防暴力破解、严格的安全响应头、内容过滤。<b>经过一次攻击性安全审计</b>，发现的漏洞已全部修复。
    </td>
    <td width="33%" valign="top">
      <h3>🪶 超轻量</h3>
      无需数据库：内容保存在受保护的文件中。安装包仅 <b>1,039 KB</b>，零依赖，公开网站零 Cookie。
    </td>
    <td width="33%" valign="top">
      <h3>😊 简单易用</h3>
      4 个问题完成引导式安装，输入 <code>/</code> 即可插入区块，也可切换到<b>可视化模式</b>（页面所见即所得），还有展示区块（客户评价、价格方案、画廊），附带入门清单。后台支持<b>7 种语言</b>（含简体中文），网站前台支持 6 种语言（暂不支持中文）。
    </td>
  </tr>
</table>

## AI 助手：提需求、审阅、发布

<p align="center">
  <img src="docs/images/zh-CN/frame-ai.webp" alt="Éclair 的 AI 助手：收到“写一篇关于如何选择品牌色彩的文章，并配一张图片”的请求后，生成了图片和一篇完整的草稿，SEO 评分 91，GEO 评分 100" width="100%">
</p>

像跟同事交代工作一样，写下你的需求：*“写一篇关于如何选择品牌色彩的文章，并配一张图片。”* 助手会先确认网站上还没有写过这个主题，然后生成图片，**按照你网站的语气**写出完整的草稿（标题、核心要点、小标题、表格、FAQ、元描述、内部链接），再连同 SEO 和 GEO 评分一起交给你。**不经你点击，任何内容都不会发布。**

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>✍️ 用你的口吻写作</h3>
      一键根据你的网站起草<b>编辑风格档案</b>：目标读者、语气、价值观、规则、图片风格。写出的每篇内容也都遵循 Éclair 的分析规则：草稿从一开始就力求高分。
    </td>
    <td width="50%" valign="top">
      <h3>🖼️ 配图一并搞定</h3>
      <b>GPT Image 2.5</b>、<b>FLUX 3</b> 或 <b>Ideogram 3</b>：根据文章内容构思特色图片，优化为 WebP 格式并配上描述（替代文本）。也可以附上你自己的照片。
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <h3>👥 直接修改你的网站</h3>
      “把 Léa Martin 连同附带的照片加到团队页面”：修改随即准备就绪，你先预览，再一键应用。撤销同样只需一键。
    </td>
    <td width="50%" valign="top">
      <h3>🛡️ 一切由你掌控</h3>
      AI 从不发布，也从不删除任何内容。密钥加密存储，设有每月预算和每日配额。<b>Claude 或 ChatGPT</b>，用你自己的密钥：无需订阅，使用 Claude Opus 5.5 时<b>每篇文章约 $0.24</b>。
    </td>
  </tr>
</table>

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/zh-CN/frame-ai-team.webp" alt="助手准备把 Léa Martin 连同她的照片加入“À propos”页面：预览、应用或忽略">
      <p align="center"><b>修改建议，确认后生效</b><br><sub>对于已发布的页面，未经你同意，什么都不会改变。</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/zh-CN/frame-ai-editor.webp" alt="编辑器中选中的一段文字和 AI 菜单：润色、修正错误、缩短、扩写、简化、翻译">
      <p align="center"><b>一键修改</b><br><sub>润色、修正错误、缩短、翻译，还能撰写 FAQ 或替代文本。</sub></p>
    </td>
  </tr>
</table>

**编辑日历。** 在日历中安排接下来的文章：添加你的想法，或让 AI 根据你的网站（业务、分类、已写文章、AI 阅读最多的页面）提出建议，再一键把每个想法写成草稿。每次调用的费用都会以 token 和美元显示，调用前后都有。可选的**自动撰写**会在日期前几天准备好草稿，你只需审阅并排期。

5 分钟即可启用，详细价格请见[指南中的 AI 助手章节](docs/GUIDE.zh-CN.md#ai-助手)。

## Claude 与 ChatGPT，用你的订阅

<p align="center">
  <img src="docs/images/zh-CN/frame-mcp.webp" alt="左侧是 Claude 请求访问网站的页面：读取内容、创建草稿、提出修改建议，绝不发布或删除。右侧是 设置 › AI 助手：MCP 连接器地址，以及已连接的应用 Claude 和 ChatGPT" width="100%">
</p>

你已经在用 Claude 或 ChatGPT 工作了？用内置的 **MCP 连接器**把它们接入你的网站：在 设置 › AI 助手 中启用它，把它的地址粘贴到 Claude 或 ChatGPT 中，再确认授权。你的 AI 会读取你的网站，获取你的编辑风格档案以及 Éclair 的 SEO 和 GEO 规则，撰写草稿，并为你已发布的页面准备修改，供你在编辑器中核对。**你的订阅负责干活：无需 API 密钥，网站零成本。**

- **它能驾驭整个网站，而不只是文字**：“给我建议一个更温暖的新外观”“用我们的四项服务重做菜单”“把 FAQ 放到表单前面”。AI 会建议一套**艺术风格**（从不编写 CSS：只用 Éclair 的设置，对比度由网站修正），重新编排页面的**版块**，准备**菜单、分类和重定向**，并读取 Éclair 的 SEO、GEO 和设计分析，了解该改进什么。每条建议都会在平常的页面中打开，并带有实时预览：你调整，你保存。
- **任何内容都不会被发布或删除**：只有草稿和修改建议，发布由你在 Éclair 中完成。
- **访问由你掌控**：采用带 PKCE 的 OAuth 2.1，登录（含双重认证）后才由你授权，一键即可撤销访问，修改密码时也会自动撤销。**每个应用的权限各自分开**（撰写、外观、网站结构、发布），由你在授权页面上勾选，还有一份**日志**，记录 AI 撰写或建议过的一切。
- **轻量**：MCP 服务器和授权功能加起来不到 100 KB 的 PHP 代码，零依赖。
- **内置助手中也能用**：使用你的 Claude 和 ChatGPT API 密钥，每次对话都可以选择 AI。

3 分钟即可完成设置，支持的订阅方案请见[指南中的 MCP 连接器章节](docs/GUIDE.zh-CN.md#mcp-连接器claude-与-chatgpt)。

## 可视化模式：所见即所得地编辑页面

<p align="center">
  <img src="docs/images/zh-CN/frame-visual.webp" alt="编辑器的可视化模式：页面以网站主题显示，“优势”区块处于选中状态，带有工具栏（上移、下移、创建副本、删除、添加、用 AI 修改），右侧面板中显示它的表单" width="100%">
</p>

在编辑器中，从**区块**切换到**可视化**：页面会以你的主题显示，和访客看到的完全一样，你可以直接在页面上修改。点击标题或段落即可输入文字，点击图片即可更换。一个小工具栏可以移动、复制、删除或添加区块；✨ 则用 AI 修改这段内容。你还可以按手机、平板或电脑的宽度检查显示效果。所有操作都能撤销和重做，可视化模式与区块模式一样：按 `Ctrl+Z` / `Cmd+Z`，或点击 ↶ ↷ 按钮；删除的区块可在提示中一键恢复，无法撤销的操作（删除页面、图片）会先请你确认。

**不知从何下手？** 在新内容中打开**用 AI 生成**，描述你的页面：目标、受众、语气、想要的版块。AI 会按照你网站的语气编排一份完整的草稿（横幅、优势、FAQ、行动号召、用于 Google 的标题和描述），链接指向你真实存在的页面，并使用你自己的图片。它不会编造任何内容：缺失的信息会标记为“[To complete: …]”，在补全之前，分析会一直提醒你。草稿会直接在可视化模式中打开。

- **对网站零影响**：可视化模式只存在于后台的预览中。你的公开页面逐字节保持不变，Lighthouse 依然是 100/100。
- **轻量**：可视化模式压缩后仅 3.3 KB，不依赖任何库。
- **支持 Claude 或 ChatGPT**：每次请求前都会显示费用（使用 Claude Sonnet 5.5 时每个页面约 $0.08），并从助手预算中扣除。MCP 连接器也能按版块编排页面。

使用说明请见[指南中的可视化模式章节](docs/GUIDE.zh-CN.md#可视化模式)和[用 AI 生成页面](docs/GUIDE.zh-CN.md#用-ai-生成页面)一节。

## 艺术风格：让你的网站与众不同

<p align="center">
  <img src="docs/images/zh-CN/directions.webp" alt="同一个陶艺网站的六种艺术风格：夜曲、画廊、陶土、海滨、课间和报刊" width="100%">
</p>

主题改变的只是配色；**艺术风格**则改变整个视觉世界：调色板、标题字体、标题大小、圆角、间距、横幅构图、优势区块的版式、色带和图标。从 **12 种风格**中选择一种，每种都围绕一个世界设计（夜晚的城市、陶艺工作室、晨报、校园操场……），按需调整，并在你的真实网站上实时查看效果。

**用 AI 构想我的风格**：用一句话描述你的业务。AI 还会阅读你网站的介绍，从具体事物出发（你的场所、你的材料、你的光线），提出 **3 种真正不同的风格**，避开你所在行业的陈词滥调和“AI 生成设计”的套路。它只在 Éclair 的设置中选择，从不编写 CSS：配色、字体和版式在应用到你的网站之前都会经过检查。预估费用：使用 Claude Sonnet 5.5 生成三个方案约 $0.03。

**一键微调**：更大胆、更简约、更多彩、精简、浅色 ↔ 深色、换一种字体。每次点击都会调整所选风格，预览随即更新；可以连续微调，也可以逐一撤销。新的版式让选择更加丰富：横幅可设为图片居左或带底框，优势可加编号，分区之间可以加细线，按钮可选实心、描边或下划线链接，还有 65 个线条图标可取代表情符号。

<p align="center">
  <img src="docs/images/zh-CN/retouches.webp" alt="陶土风格，以及每次微调后的同一页面：更大胆、更多彩、浅色 ↔ 深色、精简、换一种字体" width="100%">
</p>

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>♿ 清晰易读，有保证</h3>
      无论配色由你还是由 AI 选择，Éclair 都保证符合 WCAG 对比度：正文 <b>7:1</b>，次要文字、链接和按钮 4.5:1，带色调的背景上也不例外。已用 20,000 组随机生成的配色验证。
    </td>
    <td width="50%" valign="top">
      <h3>⚡ 始终 100/100</h3>
      只用一种标题字体（12 至 27 KB），<b>由你的服务器下载一次</b>，之后由你的网站自行提供并预加载：访客无需连接任何第三方服务，也没有布局偏移。只发送你的风格用到的规则。
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <h3>🎯 设计评分</h3>
      编辑器分析中的第三项评分，与 SEO 和 GEO 并列：标题层级、横幅、行动号召、文字节奏、全大写、空洞套话（如“seamless”“cutting-edge”……）和重复文字。
    </td>
    <td width="50%" valign="top">
      <h3>🔒 不会破坏任何功能</h3>
      HTML 保持不变：SEO、结构化数据和无障碍完全一致。6 个经典主题依然保留，逐字节不变，你随时可以切换回去。
    </td>
  </tr>
</table>

<p align="center">
  <img src="docs/images/zh-CN/frame-directions.webp" alt="设置 › 外观：在艺术风格与经典主题之间选择，下方是 12 种风格的卡片" width="80%">
</p>

这套方法和防护规则改编自 Paul Bakaus 的 [Impeccable](https://github.com/pbakaus/impeccable)（Apache 2.0 许可证）。使用说明请见[指南中的艺术风格章节](docs/GUIDE.zh-CN.md#艺术风格)。

### 借助 Claude 更进一步：Thierry Skill

想要真正量身定制的网站？Éclair 自带 **Thierry Skill**，一位为 Claude Code 准备的艺术总监。它先找出属于你业务的核心创意，由此推导出完整的体系（字体、色彩、构图、动效），优先尝试 Éclair 自带的设置，再构建符合约定的**网站主题**：经 `tools/validate.php` 校验，可直接在“主题”中导入。它会在三种宽度下查看效果并打分，确认无误后才交付。未经你同意，不会激活任何内容。

```bash
npx skills@latest add Jacckisback/eclair-cms
```

方法与规则：[`skills/thierry-skill`](skills/thierry-skill/SKILL.md)（法语）；在 Éclair 上交付：[参考 12](skills/thierry-skill/references/12-theme-eclair.md)。

## 主题与商店

<p align="center">
  <img src="docs/images/zh-CN/themes.webp" alt="同一个网站分别使用 Éclair 的 6 个主题：Éclair、杂志、工坊、工作室、商店和高对比" width="100%">
</p>

**内置 6 个主题**：Éclair、杂志、工坊、工作室、商店和高对比。在 设置 › 外观 中挑选，保存之前就能在电脑或手机上**实时预览**你的真实网站。页眉可选是否居中，列表可选网格或列表样式，主色和字体随你选择。每个主题只是一个 1.5 至 3 KB 的样式表：HTML 不变，速度、无障碍和 SEO 自然也不变。如需自行微调，可在**自定义 CSS** 中添加规则：它位于主题之后，更新时会被保留。**微动画**选项：卡片、优势和图片会在滚动时滑入，仅用 CSS 实现（不到 1 KB，无脚本），页面加载时不做任何动画；对偏好减少动态效果的访客会自动关闭。

<p align="center">
  <img src="docs/images/shop.webp" alt="Éclair 的商品详情页：照片图库、划线价、规格、连接 Stripe 的“购买”按钮、配送与退货信息；右侧是手机上的商品目录" width="100%">
</p>

**轻量商店模式**：无需笨重的电商系统，也能销售你的商品。每件商品都有自己的详情页，**购买**按钮直接通向 **Stripe、PayPal 或 Revolut Business 付款链接**，仅此而已：没有购物车，没有数据库，你的服务器上也不保存任何银行卡数据。唯一的费用是支付服务商的手续费：例如使用欧洲标准卡付款，Revolut Business 每笔 **1% + €0.20**，Stripe 每笔 **1.5% + €0.25**[^stripe]。

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>🛍️ 会卖货的详情页</h3>
      照片图库、价格和划线价、<b>无需 JavaScript 的规格选择</b>（尺码、颜色）、库存，清楚标明运费和退货信息，并推荐相关商品。商品目录支持按分类筛选，还有可放在首页的<b>商品</b>区块。
    </td>
    <td width="50%" valign="top">
      <h3>💳 Stripe、PayPal 或 Revolut</h3>
      每件商品（或每个规格）对应一个 Stripe、PayPal 或 Revolut Business <b>付款链接</b>：由你的支付服务商负责收款、发送收据并处理退款。<b>无需订阅</b>：Éclair 不收订阅费。
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <h3>🔎 专为 Google 优化</h3>
      <b>Product 和 Offer</b> 结构化数据（价格、库存、配送、退货政策）、支柱分类，以及 <b>Google Merchant Center 商品 Feed</b>，让你的商品免费出现在“购物”（Shopping）标签页中。
    </td>
    <td width="50%" valign="top">
      <h3>🤖 被 AI 引用</h3>
      价格和库存状态会写入 <code>llms.txt</code> 和每个详情页的 Markdown 版本。AI 助手能根据你的照片撰写商品详情页，但绝不会编造价格。
    </td>
  </tr>
</table>

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/zh-CN/frame-appearance.webp" alt="设置 › 外观：选择主题，并实时预览网站">
      <p align="center"><b>实时预览</b><br><sub>在你的真实网站上试用每个主题，保存之前什么都不会发布。</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/zh-CN/frame-product.webp" alt="商品详情页的编辑器：价格、划线价、库存状态、Stripe 付款链接和照片">
      <p align="center"><b>商品详情</b><br><sub>价格、Stripe 链接、照片和规格，都在编辑器顶部。</sub></p>
    </td>
  </tr>
</table>

只有发布了法律声明和销售条款之后，商店才能开放。完整使用说明请见[指南中的商店章节](docs/GUIDE.zh-CN.md#商店)。

## 一键更新，备份到 Google Drive

Éclair 发布新版本时，仪表盘会提醒你。何时安装由你决定：先提醒你备份，再勾选一个复选框，最后点一下即可。

- **签名并经过验证**：每个版本的发布公告都由维护者签名（Ed25519），随后 Éclair 会**在改动任何东西之前**检查安装包、每个文件，以及它们与你的 PHP 版本是否兼容。
- **内容毫无风险**：只有代码会改变。内容、图片、账户、设置和自定义 CSS 都保持不变，你修改过的 `.htaccess` 也会保留。
- **自动回退**：安装完成后，Éclair 会检查你的网站和后台是否像以前一样正常响应；如果不正常，它会自动回退到旧版本。你也可以随时点一个按钮回退到旧版本。

**备份到 Google Drive**：只需一个简单的代码（google.com/device）就能连接你的 Drive，选择“每天”或“每周”，Éclair 就会把网站的完整副本发送到那里。它只能访问自己创建的文件，保留最近的备份（默认 8 份），大型网站会分块上传，并支持断点续传。API 密钥永远不会离开你的服务器。第一次使用时，后台会一步步引导你创建自己的 Google 应用：免费，大约十分钟，只需一次。

使用说明请见[指南中的更新、备份、迁移章节](docs/GUIDE.zh-CN.md#更新备份迁移)。

## Éclair 与 WordPress 对比

| | 传统 WordPress | ⚡ Éclair |
|---|---|---|
| **安装** | 先创建 MySQL 数据库，再运行安装向导 | ✅ 上传文件夹，回答 4 个问题 |
| **数据库** | 必须使用 MySQL | ✅ 无需（受保护的文件） |
| **安装包大小** | ≈ 35 MB[^wp] | ✅ 1,039 KB |
| **SEO、站点地图、结构化数据** | 需要安装并维护插件 | ✅ 内置 |
| **GEO：llms.txt、Markdown、AI 爬虫** | 依赖插件，很少完整 | ✅ 内置 |
| **公开页面** | 每次访问都重新生成，除非安装缓存插件 | ✅ 从静态缓存直接输出 |
| **公开网站上的 Cookie** | 往往很多 | ✅ 没有 |
| **双重认证、通行密钥、防暴力破解** | 需要插件 | ✅ 内置 |
| **插件更新** | 频繁，是安全漏洞的头号来源 | ✅ 没有插件需要更新 |
| **自动备份** | 需要安装插件（UpdraftPlus……） | ✅ 内置：每天或每周备份到 Google Drive，也可直接下载 |
| **AI 助手（写作、配图）** | 依赖插件，往往还要订阅 | ✅ 内置：Claude 或 ChatGPT，使用你自己的密钥 |
| **主题与设计** | 需要另行安装，往往很臃肿，有时还要付费 | ✅ 内置 6 个主题和 12 种艺术风格，AI 可量身推荐，支持实时预览 |
| **在线销售** | WooCommerce：插件、数据库、更新 | ✅ 内置轻量商店，通过 Stripe、PayPal 或 Revolut 付款链接收款 |

## 性能

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/zh-CN/performance-dark.webp">
  <img src="docs/images/zh-CN/performance-light.webp" alt="Lighthouse：性能、无障碍、最佳做法和 SEO 均为 100。响应时间 0.7 ms，压缩后的 HTML 为 7 至 10 KB，JavaScript 1.2 KB，0 个 Cookie" width="100%">
</picture>

以上数据在本地演示网站上测得（PHP 8.3，带插图的首页和一篇 600 词的文章），使用 Lighthouse 12 分别测试移动端和桌面端；不同轮次之间分数可能相差 1 分。实现方式：

- **自动静态缓存**：每个页面只生成一次，之后由 `index.php` 直接输出。每次修改后缓存会自动清空。
- **CSS 内联在页面中**，使用系统字体，或一种自托管并预加载的标题字体（艺术风格）：没有阻塞渲染的请求，也没有布局偏移。
- **上传时自动优化图片**：缩放尺寸，转换为**响应式 WebP**（480 至 1600 px），写明宽高并延迟加载。
- **公开网站只有一个脚本**，延迟加载，压缩后仅 1.2 KB。通过 `.htaccess` 启用 Brotli 或 Gzip 压缩和一年的浏览器缓存。

在真实的虚拟主机上，还需要加上主机的网络延迟和 PHP 启动时间。

## SEO 与 GEO：被 Google 找到，被 AI 引用

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/zh-CN/geo-dark.webp">
  <img src="docs/images/zh-CN/geo-light.webp" alt="一篇已发布的文章会生成带 JSON-LD 的 HTML 页面、带 IndexNow 的站点地图、RSS 订阅、llms.txt、Markdown 版本和 robots.txt，供 Google、Bing、ChatGPT、Perplexity、Gemini、Claude 和 Copilot 读取" width="100%">
</picture>

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>🔎 SEO</h3>
      <ul>
        <li><b>实时分析</b>并给出评分：标题、元描述、关键词、结构、内部链接、替代文本……</li>
        <li><b>JSON-LD 结构化数据</b>：Organization 或 LocalBusiness、BlogPosting、FAQPage、BreadcrumbList、作者……</li>
        <li>包含图片和 <code>hreflang</code> 的站点地图、全文 RSS 订阅、带<b>自动生成分享图</b>的 Open Graph。</li>
        <li>网址变更时<b>自动 301 重定向</b>，另有重定向管理器，方便迁移旧网站。</li>
        <li><b>旧网站</b>：Wayback Machine 找回你的域名过去的网址，AI 为每个网址写一个全新的页面，让仍指向它们的链接重新发挥作用。</li>
        <li><b>联盟推广链接</b>：自动添加广告声明和 <code>rel="sponsored"</code>（含亚马逊要求的声明）；AI 可据此生成对比或选购指南草稿。</li>
        <li><b>Google Discover</b>：检查文章是否“为 Discover 做好准备”（大图、标题、作者），用 Google Trends 的今日趋势寻找选题，并只在文章中展示合规的 AdSense 广告（同意消息、<code>ads.txt</code>、“广告”标签）。</li>
        <li><b>网站用途</b>：媒体、联盟推广、要重启的旧网站、展示网站或博客……仪表板会优先显示你这种用途的工具。</li>
        <li><b>IndexNow</b>：每次发布都会通知 Bing 及其他兼容的搜索引擎。</li>
        <li><b>Google Search Console</b>：在后台查看你的搜索查询、点击次数和排名，以及“触手可及”的查询（排在第 5 至 20 位），你的 AI 也能读取。</li>
        <li><b>内部链接</b>：全站审查，找出失效链接、孤立页面和重复的关键词。</li>
      </ul>
    </td>
    <td width="50%" valign="top">
      <h3>🤖 GEO（AI 问答引擎）</h3>
      <ul>
        <li>自动生成 <code>/llms.txt</code> 和 <code>/llms-full.txt</code>（<a href="https://llmstxt.org/">llmstxt.org</a> 提案）。</li>
        <li><b>每个页面都有 Markdown 版本</b>：在任意网址后加上 <code>.md</code> 即可。</li>
        <li><b>一键设置 AI 爬虫策略</b>：开放、仅限引用或关闭，覆盖 30 个爬虫（GPTBot、ClaudeBot、PerplexityBot……）。</li>
        <li><b>AI 机器人</b>：哪些 AI 在读你的页面、读了哪些、用途是什么（回答提问、建立索引、训练），不记录 IP，也不使用 Cookie。</li>
        <li><b>访问</b>：你的访客从哪里来，其中有多少来自 ChatGPT、Perplexity 或 Claude，不记录 IP，也不使用 Cookie。</li>
        <li>文章开头的<b>要点区块</b>（后台中名为“核心要点”）：AI 最爱引用的摘要。</li>
        <li><b>GEO 评分</b>：FAQ、问句式小标题、具体数据、信息来源、明确的作者（E-E-A-T）……</li>
      </ul>
    </td>
  </tr>
</table>

## 界面预览

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/zh-CN/frame-dashboard.webp" alt="Éclair 仪表盘：AI 助手输入框、最近编辑的内容、网站数据、SEO 和 GEO 平均分、待改进的页面和网站健康状况">
      <p align="center"><b>仪表盘</b><br><sub>需要改进的地方和网站健康状况，一目了然。</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/zh-CN/frame-geo.webp" alt="AI 与 GEO 设置：为人工智能爬虫选择策略">
      <p align="center"><b>AI 可见性</b><br><sub>一键允许、限制或屏蔽 AI 爬虫。</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/zh-CN/frame-media.webp" alt="Éclair 媒体库及已上传的图片">
      <p align="center"><b>媒体库</b><br><sub>图片自动缩放并转换为 WebP。</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/frame-dark.webp" alt="公开网站文章的深色模式">
      <p align="center"><b>自动深色模式</b><br><sub>网站会根据每位访客的主题自动切换。</sub></p>
    </td>
  </tr>
</table>

<sub>截图来自“Atelier Nova”，一个用 Éclair 搭建的虚构演示网站（插图均为原创）。后台界面为简体中文，演示内容为法语。</sub>

## 安全

Éclair 为恶劣环境而设计：共享主机，以及全天候尝试破解密码的机器人。

- **没有数据库**，因此不存在 SQL 注入。数据文件有双重保护（`.htaccess` 和一行 `<?php exit; ?>`），权限私有，并以原子方式写入。
- **加固的登录**：密码使用 Argon2id 哈希，按网络和账户分别限流（攻击者永远无法把你常用的设备锁在门外），支持带恢复码的**双重认证**，以及**通行密钥**（Passkey）：无需密码，用指纹或安全密钥即可登录。
- **敏感操作需再次输入密码**，临时密码必须修改，会话时间短且可随时撤销。
- **公开网站全面防护**：严格的 Content-Security-Policy，基于白名单的内容过滤，没有开放重定向，图片重新编码。
- **受保护的安装过程**：2 小时安装时限，并且在任何重定向之前由服务器自行验证网站地址。
- **签名更新**：每个版本发布时都附有维护者的 Ed25519 签名，你的网站在安装前会先验证签名；即使 GitHub 仓库被入侵，也无法把代码推送到你的网站。
- **安全页面**：文件完整性检查、目录保护测试、安全日志、一键备份或备份到 Google Drive。
- **MCP 连接器默认关闭**：启用后，采用带 PKCE 的 OAuth 2.1，须登录后授权，令牌经过哈希处理且可撤销，每个应用的权限各自分开，无法发布或删除任何内容。
- **三种角色**：管理员、编辑和**投稿者**，投稿者撰写草稿，但不能让任何内容上线或下线（这条规则由网站在每次保存时执行，而不只是在界面上）。
- **草稿预览链接**，供没有账户的审阅者使用：私密、7 天有效、可撤销，绝不会被索引或缓存；只保存令牌的哈希值。

> [!NOTE]
> **攻击性安全审计。** 竞态条件、暴力破解、重定向、注入、恶意文件：共发现 17 个漏洞（2 个高危、7 个中危、8 个低危），已全部修复。随后在修复后的版本上重放了 13 个攻击场景：全部被成功拦截。自动化测试（`php tests/run.php`）覆盖了其中的大部分。

详情请见[指南中的安全章节](docs/GUIDE.zh-CN.md#安全)。

## 3 分钟完成安装

<p align="center">
  <img src="docs/images/zh-CN/install.webp" alt="三步完成安装：上传文件夹，回答四个问题，网站上线" width="100%">
</p>

1. **下载**安装包 [`eclair-cms-2.6.0.zip`](https://github.com/Jacckisback/eclair-cms/raw/main/dist/eclair-cms-2.6.0.zip)（1,039 KB）并解压。
2. **把 `eclair` 文件夹里的内容上传**到主机的公开目录（`public_html`、`www`……），包括隐藏的 `.htaccess` 文件。
3. **打开你的网站地址**：安装向导随即启动。回答四个问题，撒一把彩纸，网站就带着第一批页面上线了。

**环境要求**：PHP 8.1 及以上（推荐 8.3），Apache 或 LiteSpeed（几乎所有虚拟主机都满足：Hostinger、IONOS、OVHcloud……），以及 HTTPS 证书。安装向导会检查所有条件并告诉你如何修正。也支持 Nginx（[配置方法](docs/GUIDE.zh-CN.md#nginx)）。

> [!TIP]
> 出于安全考虑，必须在首次访问后的 **2 小时**内完成安装。超时后，请通过 FTP 删除 `data/install-window.php` 并刷新页面。

## 文档

[完整指南](docs/GUIDE.zh-CN.md)详细介绍了其余内容：

- [安装](docs/GUIDE.zh-CN.md#安装)：环境要求、网站类型、入门步骤
- [功能详解](docs/GUIDE.zh-CN.md#功能详解)：速度、SEO、GEO、区块编辑器
- [日常使用](docs/GUIDE.zh-CN.md#日常使用)和[可视化模式](docs/GUIDE.zh-CN.md#可视化模式)
- [艺术风格](docs/GUIDE.zh-CN.md#艺术风格)、[主题](docs/GUIDE.zh-CN.md#主题)和[商店](docs/GUIDE.zh-CN.md#商店)：用 AI 量身定制视觉风格、设计评分、实时预览、商品详情页、Stripe、PayPal、Revolut、Google Shopping
- [AI 助手](docs/GUIDE.zh-CN.md#ai-助手)：启用、编辑风格档案、用 AI 生成页面、费用、安全
- [MCP 连接器](docs/GUIDE.zh-CN.md#mcp-连接器claude-与-chatgpt)：用你的订阅使用 Claude 和 ChatGPT
- [更新、备份、迁移](docs/GUIDE.zh-CN.md#更新备份迁移)：一键更新、Google Drive 备份、恢复备份
- [故障排除](docs/GUIDE.zh-CN.md#故障排除)：忘记密码、404 或 500 错误、Nginx……

## 开发者

PHP 8.1+，不依赖框架，也不需要 Composer：`eclair/app/lib/` 中是简单的类，加上 PHP 视图和原生 JavaScript。

```bash
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 -t eclair tools/router.php   # 开发服务器
php tests/run.php                                                           # 2342 项单元与 HTTP 检查
php tools/build.php                                                         # 生成可发布的安装包
```

项目结构和主题定制：请参阅[开发者指南](docs/GUIDE.zh-CN.md#开发者指南)。

## 许可证

Éclair CMS 是自由软件，以 **GNU AGPL v3 only 许可证**（AGPL-3.0-only，见 [`LICENSE`](LICENSE)）发布。这对你意味着：

- **安装和使用 Éclair，无论是用于你自己的网站还是客户的网站，依然自由、免费**，包括用于商业用途。
- **修改它也一样。** 只有一项义务：如果你把 Éclair 的**修改版本**提供给他人使用，无论是分发给他们，还是通过网络（例如一个上线的网站）提供，你都必须以同样的许可证向他们提供该版本的源代码。你的内容、图片和自定义 CSS 不受影响：它们是你的数据，而不是 Éclair 的代码。
- 1.10.0 及之前发布的版本仍按其原始许可证提供：见 [`NOTICE`](NOTICE)。

**商业许可证**：如需在产品或服务中集成 Éclair 而不承担 AGPL 的义务，可获取商业许可证（thierry.gustin@gmail.com）。

**商标**：许可证涵盖的是代码，而不是名称和标志。“Éclair CMS”是商标：见 [`TRADEMARK.md`](TRADEMARK.md)。如需参与贡献，见 [`CONTRIBUTING.md`](CONTRIBUTING.md)（需签署 [CLA](CLA.md)）。

部分图标源自 [Lucide](https://lucide.dev)（ISC 许可证），艺术风格则借鉴了 [Impeccable](https://github.com/pbakaus/impeccable) 的方法（Apache 2.0 许可证）：见 [`THIRD-PARTY-NOTICES.txt`](THIRD-PARTY-NOTICES.txt)。

<br>

<p align="center"><sub>⚡ Éclair，献给想要一个快速、易被搜索到、省心网站的自由职业者和小企业。</sub></p>

<p align="center"><sub>作者：<a href="https://thierrygustin.com/">Thierry Gustin</a></sub></p>

[^stripe]: 针对欧洲经济区标准卡。Revolut Business：1% + €0.20，欧洲经济区以外的卡为 2.8% + €0.20（[Revolut 帮助中心](https://help.revolut.com/en-ES/business/help/merchant-accounts/fees/how-much-does-it-cost-to-accept-card-payments/)，2026 年 10 月 31 日核实）。Stripe 在法国：1.5% + €0.25，高级卡为 2.8% + €0.25，欧洲经济区以外的卡为 3.15% + €0.25（[stripe.com/fr/pricing](https://stripe.com/fr/pricing)，2026 年 10 月 30 日核实）。PayPal 在法国：刷卡 1.2% + €0.35，使用 PayPal 账户 2.9% + €0.35（[PayPal 收费标准](https://www.paypal.com/fr/business/paypal-business-fees)，2026 年 10 月 31 日核实）。Stripe 和 Revolut 的付款链接已包含在内，不另收费。

[^wp]: WordPress 7.1.4 官方安装包：37,239,942 字节，即 35.5 MB（[下载链接](https://downloads.wordpress.org/release/wordpress-7.1.4.zip)，2026 年 10 月 29 日核实）。
