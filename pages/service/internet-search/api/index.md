# 夸克网盘相关服务

## 夸克分享链接的收录和搜索

查看源代码：[common.php](https://github.com/MoonLord-LM/MyPages/blob/master/pages/service/internet-search/api/common.php)  

### API 清单

| URL | 说明 |
| --- | --- |
| [https://www.moonlord.cc/service/internet-search/api/import.php](https://www.moonlord.cc/service/internet-search/api/import.php) | POST 导入夸克分享链接<br>可传入任意文本参数，会自动识别，批量提取保存 |
| [https://www.moonlord.cc/service/internet-search/api/data.php](https://www.moonlord.cc/service/internet-search/api/data.php) | 触发链接有效性检查<br>触发后，在后台异步单线程执行任务<br>检查完成后，生成全量数据的 gzip 压缩包（json、min-json、csv、sql）<br><br>生成的 `.min.json.gz` 文件，和 `.json.gz` 类似，只是做了精简<br>只保留 `check_valid`=1 的验证有效的数据<br>只保留 6 个核心字段：<br>share_title、share_desc、share_url、share_time、file_count、file_size |
| [https://www.moonlord.cc/service/internet-search/api/search.php](https://www.moonlord.cc/service/internet-search/api/search.php) | 模糊搜索数据，只返回 `check_valid`=1 的验证有效数据<br><br>可选参数：<br>`q` 搜索关键词（最长 100 字符，不传返回全部数据）<br>`match_mode` 指定匹配模式（ngram、like，默认值 ngram）<br>`limit` 每页条数（1-1000，默认值 100）<br>`offset` 起始位置（默认值 0）<br><br>返回字段：<br>`total` 符合条件的资源总数、`total_size` 这些资源的总文件大小（字节，字符串）<br>`items` 当前页的数据 |
| [https://www.moonlord.cc/service/internet-search/api/export.php](https://www.moonlord.cc/service/internet-search/api/export.php) | 查看或导出数据<br>默认只查看数据统计，以及最近更新的 20 条数据<br><br>可选参数：<br>`check_valid` 按有效性过滤（0=未验证、1=验证有效、2=验证失效）<br>`download_format` 按指定的格式，下载全量数据的 gzip 压缩包（json、min-json、csv、sql） |
