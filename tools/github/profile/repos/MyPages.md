2026-12-25 18:11:12 +08:00  
https://github.com/MoonLord-LM/MyPages  

---
# MyPages

[![build](https://github.com/MoonLord-LM/MyPages/actions/workflows/build.yml/badge.svg)](https://github.com/MoonLord-LM/MyPages/actions/workflows/build.yml)
[![tools-cloudflare](https://github.com/MoonLord-LM/MyPages/actions/workflows/tools-cloudflare.yml/badge.svg)](https://github.com/MoonLord-LM/MyPages/actions/workflows/tools-cloudflare.yml)
[![tools-github](https://github.com/MoonLord-LM/MyPages/actions/workflows/tools-github.yml/badge.svg)](https://github.com/MoonLord-LM/MyPages/actions/workflows/tools-github.yml)
[![tools-search](https://github.com/MoonLord-LM/MyPages/actions/workflows/tools-search.yml/badge.svg)](https://github.com/MoonLord-LM/MyPages/actions/workflows/tools-search.yml)

Static Site Generator  
静态页面生成工具  

将 `/pages` 目录下的 Markdown 等源文件，构建为可部署的静态站点文件，输出到 `/dist` 目录  
支持静态预压缩、公共模板拼接、代码高亮、远程图片本地化、页面密码保护、自动生成列表页、站点地图和外链清单  

## [使用说明]

依赖 Node.js 运行，需要先安装 [`Node.js`](https://nodejs.org/en/download)  
执行 `build.bat` 即可完成构建  

## [生成规则]

页面生成规则，详见 [RULE.md](./RULE.md)  

## [工程结构]

```
MyPages/
├── dist/                                 # 站点构建产物
├── pages/                                # 站点源文件
├── tools/                                # 辅助工具
│   ├── cloudflare/
│   │   ├── cloudflare-list-download.bat  # 下载同步静态资源
│   │   ├── cloudflare-list-refresh.bat   # 刷新静态资源清单
│   │   └── cloudflare-pages-deploy.bat   # 上传部署到 Cloudflare Pages
│   ├── github/
│   │   ├── github-profile.bat            # 采集 GitHub 用户资料
│   │   ├── github-languages-color.bat    # 采集 GitHub Linguist 语言配色
│   └── search/
│       ├── 0-quark-file.bat              # 从文本文件，采集链接
│       ├── 1-quark-url.bat               # 从网址链接，采集链接
│       ├── 2-quark-telegram.bat          # 从 Telegram 频道，采集链接
│       ├── 3-quark-sitemap.bat           # 从网站地图 sitemap，采集链接
├── build.bat                             # 构建脚本
├── LLM.md                                # 提示信息
├── RULE.md                               # 页面生成规则
└── README.md                             # 工程说明
```
