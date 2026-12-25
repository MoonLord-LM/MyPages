# LLM Agent

## 1. 简单的 LLM Agent 服务

在 LLM 代理的基础上加入 tools 调用：自动执行模型返回的 tool_calls，将结果交还模型继续对话，直到给出最终回复  
可用工具：`read_file`、`write_file`、`run_command`（对应 MyLLMAgent 基础工具，暂未实现 sub_agent）  
查看源代码：[index.php ](https://github.com/MoonLord-LM/MyPages/blob/master/pages/service/llm-agent/api/index.php)  

### API 清单

| URL | 说明 |
| --- | --- |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1](https://www.moonlord.cc/service/llm-agent/api/index.php/v1) | 配置地址 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models) | 查看模型列表 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models/glm-4.7-flash](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models/glm-4.7-flash) | 查看模型信息 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/chat/completions](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/chat/completions) | POST 调用 Agent |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/view](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/view) | 查看调用日志 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/clear](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/clear) | 清空调用日志 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify) | POST 验证密码，返回 session_id 和 expires_at |

### 工具清单

| 工具 | 参数 | 说明 |
| --- | --- | --- |
| read_file | `path` 必填，`start_line`、`end_line` 可选 | 读取工作目录内文本文件，支持按行范围读取 |
| write_file | `path`、`content` 必填 | 写入工作目录内文本文件，不存在则创建，已存在则覆盖 |
| run_command | `command` 必填，`timeout` 可选 | 在工作目录内执行 shell 命令，返回退出码、stdout、stderr、耗时和是否超时；`timeout` 默认 60 秒，`0` 表示不限制超时 |

### 说明

除 `/v1/auth/verify` 外，所有接口都需要请求头携带有效的 `X-Session-Id`；`session_id` 有效期 24 小时，密码使用 PBKDF2-SHA512（10000000 次迭代）校验  
模型配置共用 `/var/www/config/models.json`；工作目录 `/var/www/agent`（需 `www-data` 可写）；调用日志 `/var/www/config/agent.log`；最大工具调用轮数 10  
注意：`run_command` 以 PHP 进程用户身份执行命令，请注意访问密码和会话保护  

### 调用示例

请求格式与 OpenAI Chat Completions 一致（`tools` 由服务端固定提供，无需传入）；流式响应会推送 `agent_tool` / `agent_error` 事件，思考过程（`reasoning_content`）与最终回复均逐段流式输出，结束 chunk 含 `agent_trace`  

```bash
# 1. 验证密码，获取 session_id
curl -X POST 'https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify' \
  -H 'Content-Type: application/json' \
  -d '{ "password": "你的密码" }'

# 2. 携带 X-Session-Id 调用 Agent
curl -X POST 'https://www.moonlord.cc/service/llm-agent/api/index.php/v1/chat/completions' \
  -H 'Content-Type: application/json' \
  -H 'X-Session-Id: <session_id>' \
  -d '{ "model": "glm-4.7-flash", "messages": [{ "role": "user", "content": "在工作目录执行 echo hello" }], "stream": false }'
```

响应在 OpenAI Chat Completions 格式基础上额外包含 `agent_trace`，记录每轮工具调用的名称、参数和结果
