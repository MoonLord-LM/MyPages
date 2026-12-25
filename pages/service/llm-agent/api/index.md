# LLM Agent

## 简单的 LLM Agent 服务

在 LLM 代理服务的基础上，加入系统提示词和工具调用支持  
可用工具：`read_file`、`write_file`、`run_command`、`ask_user`  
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
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/ask_user/answer](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/ask_user/answer) | POST 提交 ask_user 的回答 |

### 工具清单

| 工具 | 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- | --- |
| read_file   | `path`     | 文本 | 是 | 读取文件路径（相对工作目录，或绝对路径） |
| write_file  | `path`     | 文本 | 是 | 写入文件路径（相对工作目录，或绝对路径） |
|             | `content`  | 文本 | 是 | 文本内容（UTF-8 编码，\n 换行符） |
| run_command | `command`  | 文本 | 是 | 要执行的 shell 命令（在工作目录内执行） |
|             | `timeout`  | 整数 | 否 | 执行超时时间（整数，单位秒，范围 1-3600，默认 60 秒） |
| ask_user    | `question` | 文本 | 是 | 要向用户提出的问题 |
|             | `options`  | 数组 | 否 | 可选项列表（字符串数组），用户也可以手动输入文本 |

`ask_user` 调用时会通过 SSE 推送 `agent_ask_user` 事件（包含唯一 `id`、`question`、`options`、`expires_at`），前端通过 `/v1/ask_user/answer` 提交 JSON `{ "id": "...", "answer": "...", "source": "option|text" }`；提问记录保存在 `/var/www/config/agent.ask-user.json`，24 小时后过期
