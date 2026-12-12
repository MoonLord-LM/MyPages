# 站点镜像

## 主站

部署在自建服务器上，使用 CloudFlare 代理，使用 GitHub Webhooks 自动同步  

[https://www.moonlord.cc](https://www.moonlord.cc)  
[https://moonlord.cc](https://moonlord.cc)  
[https://01.moonlord.cc](https://01.moonlord.cc)  
[https://02.moonlord.cc](https://02.moonlord.cc)  

## GitHub Pages 镜像站点

部署在 GitHub Pages 上，使用 GitHub Actions 自动同步  

[https://github.moonlord.cc](https://github.moonlord.cc)  

## CloudFlare Pages 镜像站点

部署在 CloudFlare Pages 上，使用 GitHub Actions + Cloudflare Wrangler 自动同步  

[https://cloudflare.moonlord.cc](https://cloudflare.moonlord.cc)  

由于带宽资源和存储空间整体较优，一些大的静态资源文件仅在这个站点部署  

## Vercel 镜像站点

部署在 Vercel 上，使用 GitHub App 自动同步  

[https://vercel.moonlord.cc](https://vercel.moonlord.cc)  

## Netlify 镜像站点

部署在 Netlify 上，使用 GitHub App 自动同步  

[https://netlify.moonlord.cc](https://netlify.moonlord.cc)  

## 站点 Clean URL / Pretty URL 效果

GitHub 倾向于兼容所有链接  
CloudFlare 倾向于使用最短链接  
Vercel 的效果依赖于 `/vercel.json` 文件的配置  

| 站点 | /mirror.html | /about/ | /about | /index | /index.html |
| -- | -- | -- | -- | -- | -- |
| 主站 | [链接](https://www.moonlord.cc/about/mirror.html) ✅ | [链接](https://www.moonlord.cc/about/) ✅ | [链接](https://www.moonlord.cc/about) ✅ 301 跳转 | [链接](https://www.moonlord.cc/about/index) ✅ | [链接](https://www.moonlord.cc/about/index.html) ✅ |
| GitHub | [链接](https://github.moonlord.cc/about/mirror.html) ✅ | [链接](https://github.moonlord.cc/about/) ✅ | [链接](https://github.moonlord.cc/about) ✅ 301 跳转 | [链接](https://github.moonlord.cc/about/index) ✅ | [链接](https://github.moonlord.cc/about/index.html) ✅ |
| CloudFlare | [链接](https://cloudflare.moonlord.cc/about/mirror.html) ℹ️ 308 跳转 | [链接](https://cloudflare.moonlord.cc/about/) ✅ | [链接](https://cloudflare.moonlord.cc/about) ✅ 308 跳转 | [链接](https://cloudflare.moonlord.cc/about/index) ℹ️ 308 跳转 | [链接](https://cloudflare.moonlord.cc/about/index.html) ℹ️ 308 跳转 |
| Vercel | [链接](https://vercel.moonlord.cc/about/mirror.html) ✅ | [链接](https://vercel.moonlord.cc/about/) ✅ | [链接](https://vercel.moonlord.cc/about) ℹ️ 200 无跳转 | [链接](https://vercel.moonlord.cc/about/index) ✅ | [链接](https://vercel.moonlord.cc/about/index.html) ✅ |
| Netlify | [链接](https://netlify.moonlord.cc/about/mirror.html) ✅ | [链接](https://netlify.moonlord.cc/about/) ✅ | [链接](https://netlify.moonlord.cc/about) ℹ️ 200 无跳转 | [链接](https://netlify.moonlord.cc/about/index) ✅ | [链接](https://netlify.moonlord.cc/about/index.html) ✅ |

## 站点 HTTP Range Requests / 206 Partial Content 效果

发送 3 种 `Range` 请求头，测试 `/favicon.ico`

| 站点 | 单段范围 `bytes=0-99` | 尾部范围 `bytes=-100` | 多段范围 `bytes=0-9,20-29` |
| -- | -- | -- | -- |
| 主站 | ✅ 206 Partial Content | ✅ 206 Partial Content | ✅ 206 multipart/byteranges |
| GitHub | ✅ 206 Partial Content | ✅ 206 Partial Content | ⚠️ 200 返回全文 |
| CloudFlare | ✅ 206 Partial Content | ✅ 206 Partial Content | ✅ 206 multipart/byteranges |
| Vercel | ✅ 206 Partial Content | ✅ 206 Partial Content | ⚠️ 200 返回全文 |
| Netlify | ✅ 206 Partial Content | ✅ 206 Partial Content | ⚠️ 200 返回全文 |

## 站点 404 Not Found 效果

请求不存在的路径 `/404/404/404.html`  

| 站点 | 状态码 | 返回内容 |
| -- | -- | -- |
| 主站 | [/404/404/404.html](https://www.moonlord.cc/404/404/404.html) ✅ 404 | 展示 /404.php、/404.html 文件，或 Nginx 默认 404 页面 |
| GitHub | [/404/404/404.html](https://github.moonlord.cc/404/404/404.html) ✅ 404 | 展示 /404.html 文件，或 GitHub 默认 404 页面 |
| CloudFlare | [/404/404/404.html](https://cloudflare.moonlord.cc/404/404/404.html) ✅ 404 / ⚠️ 200 | 展示 /404.html 文件（404），或展示首页（200） |
| Vercel | [/404/404/404.html](https://vercel.moonlord.cc/404/404/404.html) ✅ 404 | 展示 /404.html 文件，或 Vercel 默认 404 页面 |
| Netlify | [/404/404/404.html](https://netlify.moonlord.cc/404/404/404.html) ✅ 404 | 展示 /404.html 文件，或 Netlify 默认 404 页面 |

CloudFlare 存在 [Single-page application (SPA) rendering](https://developers.cloudflare.com/pages/configuration/serving-pages/) 机制，因此存在差异  

## 站点 HTML 压缩效果

所有站点均已部署 `.br` 和 `.gz` 预压缩文件，未部署 `.zst` 文件  
发送不同的 `Accept-Encoding` 请求头，测试 `/index.html`  
对比 `Content-Encoding`、`ETag` 和传输大小，判断压缩方式  

| 站点 | 支持 gz 压缩 | 支持 br 压缩 | 支持 zstd 压缩 | 使用 gz 预压缩文件 | 使用 br 预压缩文件 |
| -- | -- | -- | -- | -- | -- |
| 主站 | ✅ | ✅ | ✅ | ℹ️部分使用 | ℹ️部分使用 |
| GitHub | ✅ | ❌ | ❌ | ⚠️未使用 | ⚠️未使用 |
| CloudFlare | ✅ | ✅ | ❌ | ⚠️未使用 | ⚠️未使用 |
| Vercel | ✅ | ✅ | ❌ | ⚠️未使用 | ⚠️未使用 |
| Netlify | ✅ | ✅ | ❌ | ⚠️未使用 | ⚠️未使用 |
