# 夸克网盘相关服务

## 夸克分享链接的收录和搜索

公共组件源代码：[common.php ](https://github.com/MoonLord-LM/MyPages/blob/master/pages/service/internet-search/quark/common.php)  

### API 清单

| URL | 说明 |
| --- | --- |
| [https://www.moonlord.cc/service/internet-search/quark/import.php](https://www.moonlord.cc/service/internet-search/quark/import.php) | POST 批量导入夸克分享链接<br>可传入任意文本参数，会自动识别提取 |
| [https://www.moonlord.cc/service/internet-search/quark/data.php](https://www.moonlord.cc/service/internet-search/quark/data.php) | 触发链接有效性检查<br>触发后，在后台单线程异步执行任务 |
| [https://www.moonlord.cc/service/internet-search/quark/search.php](https://www.moonlord.cc/service/internet-search/quark/search.php) | 模糊搜索数据<br><br>必需参数：<br>`q` 搜索关键词（最长 100 字符）<br><br>可选参数：<br>`check_valid` 按有效性过滤（0=未验证、1=验证有效、2=验证失效）<br>`match_mode` 指定匹配模式（ngram、like）<br>`limit` 每页条数（1-1000，默认值 100）<br>`offset` 起始位置（默认值 0） |
| [https://www.moonlord.cc/service/internet-search/quark/export.php](https://www.moonlord.cc/service/internet-search/quark/export.php) | 查看或导出最近更新的记录<br>默认只查看数据统计，以及最近更新的 20 条数据<br><br>可选参数：<br>`check_valid` 按有效性过滤（0=未验证、1=验证有效、2=验证失效）<br>`download_format` 按指定的格式，下载完整数据的 gzip 压缩包（json、csv、sql）<br> |
