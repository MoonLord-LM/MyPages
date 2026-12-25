# LLM Agent

## 1. 简单的 LLM Agent 服务

在 LLM 代理的基础上加入简单的 tools 调用功能，自动执行模型返回的 tool_calls，再把工具结果交还给模型继续对话，直到模型给出最终回复  
可用工具：`read_file`、`write_file`、`run_command`，对应 MyLLMAgent 的基础工具（暂未实现 sub_agent）  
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
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify) | POST 验证密码，返回 session_id 和 expires_at（无需 X-Session-Id） |

### 工具清单

| 工具 | 参数 | 说明 |
| --- | --- | --- |
| read_file | `path` 必填，`start_line`、`end_line`、`max_chars` 可选 | 读取工作目录内的文本文件，返回文件大小、修改时间、总行数、内容等，支持按行范围和最大字符数截断 |
| write_file | `path`、`content` 必填 | 写入工作目录内的文本文件，文件不存在则创建，已存在则覆盖全部内容 |
| run_command | `command` 必填，`timeout` 可选 | 在工作目录内执行 shell 命令，返回退出码、stdout、stderr、耗时和是否超时；`timeout` 默认 60 秒，可指定更大值，`0` 表示不限制超时 |

### 访问验证

使用 PBKDF2-SHA512（10000000 次迭代，盐值 `AGENT_PASSWORD_SALT`）对密码派生后，与内置的 `AGENT_PASSWORD_HASH` 常量比对  
除验证接口外，所有接口都需要在请求头携带有效的 `X-Session-Id`，否则返回 401  
`session_id` 保存在 `/var/www/config/agent.sessions.json`，有效期 24 小时；页面关闭后失效，需要重新输入密码  
前端页面会在首次加载或验证过期时弹出密码框，验证通过后自动继续原来的操作，不刷新页面  

### 配置说明

模型配置与 LLM 代理共用：`/var/www/config/models.json`（可选工作目录、轮数等常量在 index.php 中修改）  
默认工作目录：`/var/www/agent`，需要授权：`mkdir -p '/var/www/agent' && chown -R 'www-data:www-data' '/var/www/agent'`  
最大工具调用轮数：10（`MAX_TOOL_ROUNDS`），调用日志：`/var/www/config/agent.log`  
注意：`run_command` 会以 PHP 进程用户身份在服务器上执行命令，请注意访问密码和会话的保护  

### 调用示例

请求格式与 OpenAI Chat Completions 接口一致，`messages` 必填，`model` 为模型 ID，`stream` 可选  
`tools` 和 `tool_choice` 由服务端固定提供，无需在请求中传入  

```bash
# 1. 验证密码，获取 session_id
curl -X POST 'https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify' \
  -H 'Content-Type: application/json' \
  -d '{ "password": "你的密码" }'

# 2. 携带 X-Session-Id 调用 Agent
curl -X POST 'https://www.moonlord.cc/service/llm-agent/api/index.php/v1/chat/completions' \
  -H 'Content-Type: application/json' \
  -H 'X-Session-Id: <session_id>' \
  -d '{
    "model": "glm-4.7-flash",
    "messages": [{ "role": "user", "content": "在工作目录执行 echo hello 命令" }],
    "stream": false
  }'
```

响应在 OpenAI Chat Completions 格式的基础上，额外包含 `agent_trace` 字段，记录每轮工具调用的名称、参数和结果  
流式响应时，工具调用会实时推送 `agent_tool` 事件（执行前一次、执行完带 `result` 再一次），最终回复正文会逐段流式推送，结束时的 SSE chunk 包含 `agent_trace`；工具执行后上游出错时推送 `agent_error` 事件  

```json
{
  "choices": [
    {
      "index": 0,
      "message": { "role": "assistant", "content": "..." },
      "finish_reason": "stop"
    }
  ],
  "agent_trace": [
    {
      "round": 1,
      "name": "run_command",
      "arguments": { "command": "echo hello" },
      "result": { "ok": true, "command": "echo hello", "exit_code": 0, "stdout": "hello\n", "stderr": "", "timed_out": false }
    }
  ]
}
```
