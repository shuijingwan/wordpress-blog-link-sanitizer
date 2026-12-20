# WordPress Blog Link Sanitizer

`swq-blog-link-sanitizer.php` 是面向 WordPress 博客文章的单文件 MU Plugin。它解决从 ChatGPT 普通格式回答复制富文本到 Gutenberg 编辑器时，前端可能为超链接附加 `utm_source=chatgpt.com` 的问题。

当前正式生产版本为 **2026.12.19.1**，适用于 Gutenberg 博客文章的正常保存、更新和发布。

## 多语言 P1 本地候选（2026-12-20）

`2026.12.20.1` 增加 `swq_blog_link_sanitizer_preserve_translation` 过滤器。主翻译流水线在已完成正文完整性验证、即将采用 SlyTranslate 保存译文时，临时声明该正文需保留完整 URL。REST、Abilities、手动及后台队列经过同一保存路径均支持此接口。旧 REST dispatch 兼容判断仍保留，以兼容此前的生产流水线；普通编辑保存依旧按本仓库规则清理链接。过滤器在保存结束后解除。生产仍运行此前版本，候选仅在本地验收。

## 功能与适用范围

- 使用 WordPress 原生 `wp_insert_post_data` 过滤器，在正文写入数据库前自动清理普通 `post` 文章中的超链接，中文和英文文章使用同一个保存入口。
- 处理 HTTP(S)、相对地址、协议相对地址，定位 `a[href]` 和 `area[href]`，仅移除查询解码后名称为 `utm_source`、值为 `chatgpt.com` 的参数，区分大小写。
- 支持参数位于开头、中间、末尾、重复出现以及只有目标参数的场景，保留其余参数的编码、顺序、重复项、联盟营销参数和 URL fragment。只有查询字符串的相对地址清除最后一个参数时保留 `?`，以维持链接语义和区块合法性。
- 使用 HTML Tag Processor 和 WordPress 6.9 引入的 `WP_Block_Processor` 定位原始片段，保留其余 HTML、JSON 字节。文件区块的 JSON `href`、下载链接及匹配的 PDF 预览地址定向同步，导航链接、导航子菜单、社交链接的 JSON `url` 也得到清理。
- 保留普通文本、代码示例、Plaintext、代码区块、图片资源地址、嵌入 URL、其他属性和非 Web URI scheme。无目标链接的正文逐字保持原样，清理操作具有幂等性。
- 每次正常保存只处理当前文章正文。历史文章在下次正常保存时才会清理。没有前端脚本、外部库、数据库扫描、定时任务或外部 HTTP 请求。

例如：

```text
https://example.com/docs?tag=affiliate&utm_source=chatgpt.com&ref=123#intro
https://example.com/docs?tag=affiliate&ref=123#intro
```

## 安装

要求 WordPress 6.9 或更新版本的 HTML 和区块处理 API。正式版本已在 WordPress 7.2、PHP 8.5.12 环境验收。其他环境应先在本地或隔离测试站点验证。

1. 取得 [swq-blog-link-sanitizer.php](swq-blog-link-sanitizer.php)，核对版本和 SHA-256。
2. 将该单一 PHP 文件放入测试站点的 `wp-content/mu-plugins/` 目录（需要时创建该目录）。
3. 在 WordPress 的 Must-Use 插件列表确认 SWQ Blog Link Sanitizer 已加载。MU Plugin 由 WordPress 自动加载。
4. 用非公开测试草稿保存包含目标参数和其他查询参数的链接，重新加载编辑器并检查正文及区块。

安装至生产环境须遵守 [AGENTS.md](AGENTS.md) 规定的部署授权、备份和验证步骤。

正式版本 SHA-256：

```text
069b7e83545d2790292abb730fb595df8fb7d71d7d0fd564ffe71152684144d8
```

## 离线测试

提供一份本地 WordPress 6.9+ 源码副本（已在实际 WordPress 7.2 源码上验证），包含 `wp-includes/` 所需 WordPress core 文件。

```bash
php -l swq-blog-link-sanitizer.php
php -l swq-blog-link-sanitizer-test.php
php swq-blog-link-sanitizer-test.php /path/to/local-wordpress-source
sha256sum swq-blog-link-sanitizer.php
```

独立测试直接加载 WordPress 原生 HTML API、区块解析器和 hook API，覆盖 90 项清理及保存入口检查，包括联盟营销参数、重复参数、实体及百分号编码、代码保护、文件区块多重表示、嵌套区块以及不同文章类型和状态。独立测试仅使用 WordPress core 源码；不需要 SlyTranslate、Polylang 或翻译流水线，不启动 WordPress 站点，不连接数据库或模型服务。

### 翻译流水线兼容性

自定义整篇翻译工作流在 `rest_dispatch_request` 过滤器内完成精确正文写入；普通 WordPress REST 文章保存回调在该过滤器返回后执行。插件通过 `doing_filter( 'rest_dispatch_request' )` 保留自定义调度覆盖流程的精确正文语义。源文章正常保存后，翻译继承已清理的链接；历史源文如果直接进入翻译，则按照原有已验证正文完整性合同保存。

相关兼容性测试（27 项）由 [wordpress-ai-translation-pipeline](https://github.com/shuijingwan/wordpress-ai-translation-pipeline) 维护，通过显式指定本地插件文件路径测试真实 WordPress hook、生产 SlyTranslate 适配器、模拟数据库和 Polylang API，并调用正式流水线的 URL 校验、区块签名及 SHA-256 精确正文保存方法。两个仓库的运行时代码各自独立。

拆分前的组合测试共 117 项。拆分后 90 项独立测试及 27 项翻译兼容性测试均通过，按原测试顺序合并的输出与拆分前完全一致。

## 生产部署记录

2026-12-19 15:22:16（Asia/Shanghai），获得明确生产授权后，在 `/data/wwwroot/www.shuijingwanwq.com/wp-content/mu-plugins/swq-blog-link-sanitizer.php` 原子安装正式版本 `2026.12.19.1`。部署前目标文件不存在，状态记录存于 `/root/swq-mu-plugin-backups/swq-blog-link-sanitizer.20261219T152216+0800.3104757/deployment-before.json`。生产文件权限 `root:root 0644`，PHP 语法、实际 MU 加载及本地与生产 SHA-256 验证通过。

生产 WordPress REST 文章控制器实际创建中文、英文非公开验收草稿，各进行首次保存、更新、幂等重复保存及读取，随后用独立启动的 WordPress 进程重新加载并核对 REST `content.raw`、数据库原文及 SHA-256。71 项保存及兼容性检查、11 项独立重新加载检查全部通过。

| 草稿 | ID | 最终正文 SHA-256 |
| --- | ---: | --- |
| 中文 | 28386 | `8e00b622cb3e2d4d0b1b7104cd6c79a1be5f65456b080a5d59644d8e26ded998` |
| 英文 | 28387 | `57d0cd3521dfc95276c35ad932aee61968024447d8dfdff1f4e00c947684d0b4` |

目标链接参数全部移除且其余查询参数、代码和 Plaintext 内容与独立预期逐字一致。中英文 Polylang 双向关联、SlyTranslate 实际准备流程、原 URL 校验及 Gutenberg 结构签名均通过。使用与生产 SHA-256 相同的 Gutenberg JavaScript 在隔离浏览器中解析实际 REST 重载正文，全部区块有效，文件区块 JSON、下载链接及 PDF 预览地址一致。原始离线验收另外覆盖 13 组 Gutenberg 样本、117 项组合测试及原翻译套件 752 项回归。生产验收的两篇文章均保留为 draft，模型及出站 HTTP 请求均为零。

### 源码迁移来源

插件最初随 `shuijingwan/wordpress-ai-translation-pipeline` 提交 [b578ca7c409ace38b4a2307eb93efe10856aa5fd](https://github.com/shuijingwan/wordpress-ai-translation-pipeline/commit/b578ca7c409ace38b4a2307eb93efe10856aa5fd) 维护。原提交中的插件、独立仓库插件和 2026-12-19 迁移时只读核对的生产文件具有相同的 SHA-256 `069b7e83545d2790292abb730fb595df8fb7d71d7d0fd564ffe71152684144d8`。

独立仓库建立时仅迁移源码归属、拆分测试及整理文档，正式插件内容与版本保持逐字一致。生产部署记录沿用原始验收结果。

## 许可证

项目原创且有权授权的代码与文档采用 [MIT License](LICENSE)。测试使用外部本地 WordPress 源码，第三方代码及对应许可证继续归属各自项目。仓库中不包含认证凭据、WordPress 站点配置、数据库导出或第三方插件源码。

## English summary

A standalone WordPress MU plugin for removing exactly `utm_source=chatgpt.com` from web links when ordinary blog posts are saved. It preserves other URL parameters, encoding, Gutenberg markup and protected code content. The production version is `2026.12.19.1`. Install the single PHP file in `wp-content/mu-plugins/` in a test environment, and run the offline test with a local WordPress 6.9+ source tree. The production source bytes remain identical to the original translation repository commit linked above.
