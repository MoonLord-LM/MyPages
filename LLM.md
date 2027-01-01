# 默认指令

首先，在任何对话或操作步骤之前，必须读取以下文件：  
1. 如果 README.md 文件存在，则尝试读取，理解整个工程结构  
2. 如果 LLM.md 文件存在，则尝试读取，理解操作要求、已知问题、编码规范等  
3. 如果 LOCAL.md 文件存在（注意可能被 .gitignore 忽略），则尝试读取，补充本地未公开信息，包含本地可用工具、开发测试环境等  

然后，如果用户没有给出明确指令，或者只是简单的 “执行 LLM” 等模糊指令时，按以下步骤行动：  
1. 审核全部的代码和文档，尝试给出对已有内容的修改建议，不直接修改任何文件  
2. 发散性思考，例如新增功能特性、优化整体架构、保持风格一致、删除多余内容、补充编码规范，完善文档信息等  
3. 逐条审核修改建议，综合考虑修改的正确性、复杂度、改动价值，汇总提供给用户  

需要注意，后续的所有操作，都必须严格按照以下规范执行，除非得到用户的额外确认和明确同意：  
1. 只允许在当前工程所在文件夹和系统临时文件夹内新增、修改、删除文件，禁止直接访问其它文件夹的文件  
2. 禁止执行关机、重启操作，禁止关停重要的应用程序或系统服务  
3. 禁止修改当前工程的代码记录。例如禁止执行 Git Commit、Revert 等命令  



# Issue

这里记录一些已知问题  
在使用 LLM 分析代码时，请参考已有结论，避免重复报告问题  

## 调用 php 接口的路径问题

目前的站点部署方案，参考 [mirror.md](./pages/about/mirror.md)  
虽然静态页面部署在多个镜像站点，都可以访问，但是仅有主站 www.moonlord.cc 可以正常执行 php 代码  
因此，在调用 php 接口时，必须调用主站域名 www.moonlord.cc 的路径  

## deploy.php 安全性问题

脚本 deploy.php 内部已保证了部署的安全性，重复触发也不会有明显危害  
不需要增加额外的鉴权机制  

## 静态资源的管理

由于 GitHub 仓库大小有限制，因此一些大的静态资源，只在 CloudFlare Pages 上托管部署  
部署后，使用 https://cloudflare.moonlord.cc/static/* 的链接，访问静态资源文件  
另外，还需要维护 [static-cloudflare.json](https://www.moonlord.cc/static-cloudflare.json) 静态资源清单文件  

手动上传网址 https://dash.cloudflare.com/2d295aefa3699c7b878cf0468beaf53e/pages/view/moonlord/deployments/new  
自动上传脚本 [cloudflare-pages-deploy.bat](./tools/cloudflare/cloudflare-pages-deploy.bat)，将 dist 目录部署到 Cloudflare Pages  
刷新清单脚本 [cloudflare-list-refresh.bat](./tools/cloudflare/cloudflare-list-refresh.bat)，扫描 dist/static 生成静态资源清单文件  

## file_cache_utils.php 的设计简化

只提供 file_cache_set、file_cache_delete、file_cache_get、file_cache_list_all 4 个函数  
新增公共函数，抽取重复代码，可以减少代码冗余，但是没有必要  
设计的简单化和对外表现的函数的简化是更重要的  

## LLM Agent 的设计简化

随着 LLM 模型能力的不断提升，Agent 的设计应当逐渐简化，只以提供工具为主  
一些问题，现在看还是问题，以后也许就不是问题：比如上下文压缩、轮次循环限制、超时时间限制、文件大小限制等等  
因此，要注意避免过度设计：例如 /var/tmp 的临时文件清理交给系统处理即可  



# TODO

这里记录一些待办事项  

## 通过 header.html 注入 CSS 代码规范性问题

目前，通过 header.html 注入的 `<style>` 会在 `<body>` 后面  
虽然可以正常解析，但是不符合 HTML 规范  



# 编码规范

## 编码格式

所有文本文件，统一使用 UTF-8 无 BOM 编码，换行符统一使用 CRLF（`\r\n`）  

## 代码修改范围

注意：/dist 目录的内容，只通过 GitHub 流水线自动构建生成，不应该在本地直接修改内容  

## 注释规范

代码本身就是最好的说明，额外的注释反而增加维护成本  
仅添加少量的注释，并且应该是对代码目标的说明，而不是复述一遍代码本身，复述没有任何意义  

## 链接规范

相对路径的链接，优先在本页面打开  
完整路径的链接，优先在新页面打开，并且设置 `target="_blank"` 和 `rel="noopener"`  

## 页面字体和大小

普通内容，优先使用 `{ font-family: "Microsoft YaHei UI", sans-serif; }` 字体  
对于代码块，要保持等宽，使用 `{ font-family: ui-monospace, SFMono-Regular, "SF Mono", Menlo, Consolas, "Liberation Mono", monospace; font-variant-ligatures: none; }` 字体  

字体大小，统一使用 px 单位  
各级标题 h1-h6 对应的字体大小，建议为 28、24、20、16、14、12px  
除首页外，其它正常的卡片的标题，建议为 20px  
按钮、输入框、导航等交互控件，建议为 16px  
普通文本，建议为 14px  

## PHP 特殊字符

为了避免 IDE 给出告警，尽量避免在非注释代码中使用中文特殊字符，可以考虑用英文特殊字符替代  

优先使用 `: ` 来替代 `：` 的写法  
优先使用 `, ` 来替代 `，` 的写法  

## PHP 代码格式

所有的 `else if` 统一写为 `elseif`  
所有的 `else` 和 `elseif` 都不做换行，写到 `}` 的同一行  

## MySQL 建表语句

避免使用 TINYINT、INT 类型，推荐统一用 BIGINT 来存储整数  
避免使用 TIMESTAMP 类型，推荐用 BIGINT、DATETIME 来存储时间  

代码示例：  

```sql
CREATE TABLE `table_name` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
    `data_time` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT '数据时间, 毫秒时间戳',
    `created_time` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) COMMENT '记录创建时间',
    `updated_time` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6) COMMENT '记录更新时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 前端性能优化

如果页面 HTML 的 CSS、JS 代码不太多，例如 100 KB 以内，建议直接内联到页面中，减少请求次数  

## CDN 资源引用规范

前端静态资源代码库，优先使用 https://cdnjs.cloudflare.com 的 CDN 服务地址  
必须使用固定版本号，并添加 SRI 完整性校验，和跨域 anonymous 属性  

代码示例：  
```html
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.12.0/styles/default.min.css" integrity="sha512-hasIneQUHlh06VNBe7f6ZcHmeRTLIaQWFd43YriJ0UND19bvYRauxthDg8E4eVNPm9bRUhr5JGeqH7FRFXQu5g==" crossorigin="anonymous">
<script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.12.0/highlight.min.js" integrity="sha512-gzqHAlI1hVdzJ4wiQj/MkppDr6zgEdCoBsrXKRidcaZsSPvNQ3Fy5p7PpMt/8mltxTxMHj1Ur5NWbJdqIfpxgA==" crossorigin="anonymous"></script>
```
