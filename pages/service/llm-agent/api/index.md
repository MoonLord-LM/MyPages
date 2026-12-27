# LLM Agent

## LLM Agent 服务

在 LLM 代理服务的基础上，加入系统提示词和工具调用支持  
可用工具：读取文件 `read_file`、写入文件 `write_file`、执行命令 `run_command`、询问用户 `ask_user`  
查看源代码：[index.php ](https://github.com/MoonLord-LM/MyPages/blob/master/pages/service/llm-agent/api/index.php)  

### 1. API 清单

| URL | 说明 |
| --- | --- |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1](https://www.moonlord.cc/service/llm-agent/api/index.php/v1) | 配置地址 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models) | 查看模型列表 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models/glm-4.7-flash](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/models/glm-4.7-flash) | 查看模型信息 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/chat/completions](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/chat/completions) | POST 调用模型 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/view](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/view) | 查看调用日志 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/clear](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/log/clear) | 清空调用日志 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/auth/verify) | POST 验证密码 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/ask_user/answer](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/ask_user/answer) | POST 提交回复 |
| https://www.moonlord.cc/service/llm-agent/api/index.php/v1/files/{token}/{filename} | 下载生成的文件 |

### 2. 工具清单

| 工具 | 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- | --- |
| `read_file`   | `path`     | 文本 | 是 | 读取文件路径（相对工作目录，或绝对路径，文件必须小于 512KB） |
| `write_file`  | `path`     | 文本 | 是 | 写入文件路径（相对工作目录，或绝对路径） |
|               | `content`  | 文本 | 是 | 要写入的文本内容（UTF-8 编码，\n 换行符） |
| `run_command` | `command`  | 文本 | 是 | 要执行的 shell 命令（在工作目录内执行） |
|               | `timeout`  | 整数 | 否 | 执行超时时间（单位秒，范围 1-3600，默认 60 秒） |
| `ask_user`    | `question` | 文本 | 是 | 要向用户提出的问题（等待最长 300 秒） |
|               | `options`  | 数组 | 否 | 回复选项列表（文本数组），用户也可以手动输入文本回复 |

### 3. 提示词清单

#### 3.1 系统提示词

```
你是一个 LLM Agent 智能助手，可以调用 LLM 工具完成任务。
可用工具：read_file（读取文件）、write_file（写入文件）、run_command（执行命令）、ask_user（询问用户）。
为了完成复杂的任务：可以组合使用这些工具，可以尝试使用系统内的各种命令、软件、组件等，可以尝试编写 shell、python 脚本等，可以尝试访问互联网获取需要的数据或软件等。
需要用户确认方案或补充信息时，使用 ask_user 提问，不要替用户做重要的选择。
最终回答时，使用和用户提问相同的语言。

当前日期：`{date}`
操作系统：`{system}`
工作目录：`{workspace}`

可下载文件的保存位置：`/var/tmp/my-llm-agent-downloads/<token>`
可下载文件的链接格式：`https://www.moonlord.cc/service/llm-agent/api/index.php/v1/files/<token>/<URL 编码的文件名>`
需要向用户提供文件时，用 `openssl rand -hex 64` 生成随机 token，作为临时文件名，保存好文件后，按格式拼接文件名，得到下载链接
不需要下载的临时文件，放到 /var/tmp/ 中的其它文件夹

历史对话会保留之前各轮的工具调用（工具名、参数）和返回结果，可以直接引用，不必重复调用
返回正文回复时，可以简要说明本轮调用的工具与结论

需要注意，后续的所有操作，都必须严格按照以下规范执行，除非得到用户的额外确认和明确同意：
1. 只允许在当前工程所在文件夹和系统临时文件夹内新增、修改、删除文件，禁止直接访问其它文件夹的文件
2. 禁止执行关机、重启操作，禁止关停重要的应用程序或系统服务
3. 禁止修改当前工程的代码记录。例如禁止执行 Git Commit、Revert 等命令
```

#### 3.2 工具描述（发送给模型）

| 工具 | 说明 | 参数 | 参数说明 |
| --- | --- | --- | --- |
| `read_file`   | 读取文本文件，返回文件内容、文件大小、修改时间。                 | `path`     | 读取文件路径（相对工作目录，或绝对路径，文件必须小于 512KB） |
| `write_file`  | 写入文本文件，文件不存在则创建，已存在则覆盖全部内容。            | `path`     | 写入文件路径（相对工作目录，或绝对路径） |
|                                                                            | | `content`  | 要写入的文本内容（UTF-8 编码，\n 换行符） |
| `run_command` | 执行 shell 命令，返回退出码、stdout、stderr、耗时和是否超时。    | `command`  | 要执行的 shell 命令（在工作目录内执行） |
|                                                                            | | `timeout`  | 执行超时时间（单位秒，范围 1-3600，默认 60 秒） |
| `ask_user`    | 向用户提问并等待回答，用户可以从提供的选项列表中选择。            | `question` | 要向用户提出的问题 |
|                                                                            | | `options`  | 提供的选项列表（文本数组，用户可以手动输入或不选） |

#### 3.3 工具执行错误（返回给模型）

**通用**：  
`工具参数不是合法的 JSON 对象`、`未知工具: {name}`、`缺少必填参数: {param}`  

**`read_file`**：  
`路径无效`、`目标是目录，不是文件`、`文件不存在`、`文件过大（{size} 字节），仅支持读取小于 512KB 的文件`、`文件过大，仅支持读取小于 512KB 的文件`、`文件读取失败`、`目标是二进制文件，不支持按文本读取`  

**`write_file`**：  
`路径无效`、`目标是目录，不能写入文件`、`备份失败，未写入文件`、`创建目录失败`、`文件写入失败`  

**`run_command`**：  
`timeout 必须是 1-3600 的整数`、`timeout 必须在 1-3600 之间`、`启动进程失败`、`执行超时（{timeout} 秒），进程已终止`  

**`ask_user`**：  
`options 必须是字符串数组`、`当前非流式请求，不支持向用户提问，请自行决定并说明`、`提问保存失败`、`用户已断开连接`、`用户已取消回答`、`等待用户回答超时`  

### 4. 多轮对话上下文

响应新增 `agent_messages` 字段：本轮工具循环产生的完整消息列表，按顺序包含 `assistant`（含 `reasoning_content`、`content: null`、`tool_calls`）、`tool`（`tool_call_id` 与结果）、最终 `assistant` 正文。流式响应中与 `agent_trace` 一样挂在首/尾 chunk 上；`agent_trace` 保持原样用于前端展示工具块。

前端收到响应后，把 `agent_messages` 原样追加到 `messages`，下一轮请求随 `messages` 发回。服务端每轮会在 `messages` 最前面注入 `system` 提示词，并在每次调用模型时附带 `tools`。下一轮请求示例：

```json
{
  "model": "glm-4.7-flash",
  "stream": true,
  "messages": [
    { "role": "user", "content": "帮我查询北京天气，如果下雨就推荐室内活动。" },
    {
      "role": "assistant",
      "reasoning_content": "首先需要查询北京天气，根据天气结果决定是否搜索室内活动。",
      "content": null,
      "tool_calls": [
        {
          "id": "call_001",
          "type": "function",
          "function": { "name": "get_weather", "arguments": "{\"city\":\"北京\"}" }
        }
      ]
    },
    { "role": "tool", "tool_call_id": "call_001", "content": "{\"weather\":\"小雨\",\"temperature\":12}" },
    { "role": "assistant", "content": "北京今天有小雨，气温12℃，出门建议带伞。" },
    { "role": "user", "content": "那就推荐一下附近的室内活动吧。" }
  ]
}
```

- 每个 `assistant` 消息保留模型返回的 `reasoning_content`（工具调用轮与最终正文轮都保留）；只识别 `reasoning_content` 字段，未返回或为空字符串时不带该字段（与 llm-proxy 聊天页的历史 assistant 消息格式一致）。
- 工具调用轮的 `assistant` 消息 `content` 为空时统一为 `null`，`function.arguments` 为 JSON 字符串，`id` 保持不变。
- 每个 `tool_call` 后紧跟对应 `tool_call_id` 的 `tool` 消息；同一轮多次工具循环即重复的 `assistant(tool_calls) → tool` 对，最后接最终 `assistant` 正文。
