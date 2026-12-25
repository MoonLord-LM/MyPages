# LLM Agent

## 简单的 LLM Agent 服务

在 LLM 代理服务的基础上，加入系统提示词和工具调用支持  
可用工具：`read_file`、`write_file`、`run_command`  
查看源代码：[index.php ](https://github.com/MoonLord-LM/MyPages/blob/master/pages/service/llm-agent/api/index.php)  

### API 清单

| URL | 说明 |
| --- | --- |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1](https://www.moonlord.cc/service/llm-agent/api/index.php/v1) | 配置地址 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models) | 查看模型列表 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models/glm-4.7-flash](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models/glm-4.7-flash) | 查看模型信息 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/chat/completions](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/chat/completions) | POST 调用模型 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/view](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/view) | 查看调用日志 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/clear](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/clear) | 清空调用日志 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify) | POST 验证密码 |

### 工具清单

| 工具 | 参数 | 必填 | 说明 |
| --- | --- | --- | --- |
| read_file   | `path`    | 是 | 读取文件路径（相对工作目录，或绝对路径） |
| write_file  | `path`    | 是 | 写入文件路径（相对工作目录，或绝对路径） |
|             | `content` | 是 | 文本内容（UTF-8 编码，\n 换行符） |
| run_command | `command` | 是 | 要执行的 shell 命令（在工作目录内执行） |
|             | `timeout` | 否 | 执行超时时间（整数，单位秒，范围 1-3600，默认 60 秒） |
