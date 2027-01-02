# LLM Agent

## LLM Agent 服务

基于一些免费的 API 资源，加入系统提示词和工具调用支持，实现简单的 LLM Agent 服务  
可用工具：  
执行命令 `run_command`、询问用户 `ask_user`、  
读取文件 `read_file`、写入文件 `write_file`、  
搜索文本 `search_text`、替换文本 `replace_text`  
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
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/settings/get](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/settings/get) | 获取会话设置 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/settings/set](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/settings/set) | POST 修改会话设置 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/ask_user/answer](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/ask_user/answer) | POST 提交回复 |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/files/upload](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/files/upload) | POST 上传文件（multipart/form-data，字段名 file） |
| [https://www.moonlord.cc/service/llm-agent/api/index.php/v1/local-cli-tools](https://www.moonlord.cc/service/llm-agent/api/index.php/v1/local-cli-tools) | 查看本地命令行工具 |
| https://www.moonlord.cc/service/llm-agent/api/index.php/v1/files/`<token>`/`<filename>` | 下载生成的文件 |

### 上传文件

`POST /v1/files/upload`，multipart/form-data 表单，字段名 `file`  
返回：`{ name, path, size_bytes, download_url }`  
文件保存到 `/var/tmp/my-llm-agent-downloads/<token>/<文件名>`，可下载，不限制大小（由 nginx、php 层限制）  
前端把服务器路径和下载链接附到用户消息中，供模型用 read_file 读取

### 2. 工具清单

#### 2.1 工具调用参数：

| 工具 | 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- | --- |
| `run_command` | `command`  | 文本 | 是 | 要执行的 shell 命令（在工作目录内执行） |
|               | `timeout`  | 整数 | 否 | 执行超时时间（单位秒，范围 1-3600，默认 60 秒） |
| `ask_user`    | `question` | 文本 | 是 | 要向用户提出的问题 |
|               | `options`  | 数组 | 否 | 提供的选项列表（文本数组，用户可以手动输入或不选） |
| `read_file`   | `path`     | 文本 | 是 | 读取文件路径（相对工作目录，或绝对路径，文件必须小于 512KB） |
| `write_file`  | `path`     | 文本 | 是 | 写入文件路径（相对工作目录，或绝对路径） |
|               | `content`  | 文本 | 是 | 要写入的文本内容（UTF-8 编码） |
| `search_text` | `directory` | 文本 | 是 | 搜索目录（相对工作目录，或绝对路径） |
|               | `include`   | 数组 | 否 | 包含的文件后缀数组，支持 * 通配符，默认 *（所有文件），如 `["*.php", "*.js"]` |
|               | `exclude`   | 数组 | 否 | 排除的文件后缀数组，支持 * 通配符，如 `["*.min.js", "*.map"]` |
|               | `source`    | 文本 | 是 | 搜索的文本内容（仅支持单行，不含换行符） |
|               | `pattern`   | 枚举 | 否 | 搜索模式：text（普通文本）或 regex（正则表达式），默认 text |
|               | `context_lines` | 整数 | 否 | 每处匹配前后各显示的上下文行数，默认 2 |
| `replace_text`| `directory` | 文本 | 是 | 替换目录（相对工作目录，或绝对路径） |
|               | `include`   | 数组 | 否 | 包含的文件后缀数组，支持 * 通配符，默认 *（所有文件） |
|               | `exclude`   | 数组 | 否 | 排除的文件后缀数组，支持 * 通配符 |
|               | `source`    | 文本 | 是 | 要替换的文本内容（仅支持单行，不含换行符） |
|               | `pattern`   | 枚举 | 否 | 替换模式：text（普通文本）或 regex（正则表达式），默认 text |
|               | `replace`   | 文本 | 是 | 替换后的文本 |

#### 2.2 工具返回字段：

**通用**：

- 成功：{ ok=true, cost_time_ms }
- 失败：{ ok=false, error_message, cost_time_ms }

**read_file**：

- 成功：{ path, size_bytes, modified_time, total_lines, content }
- 失败：{ path, error_message }，二进制文件额外返回 { size_bytes, modified_time, is_binary }

**write_file**：

- 成功：{ path, size_bytes, modified_time, total_lines, created=true }
- 成功：{ path, size_bytes, modified_time, total_lines, created=false, backup_path, backup_size_bytes, backup_modified_time, backup_total_lines }
- 失败：{ path }

**run_command**：

- 成功：{ command, exit_code, timed_out, working_directory, run_time_ms, stdout, stderr }
- 成功：{ command, exit_code, timed_out, working_directory, run_time_ms, stdout_file, stdout_size_bytes, stdout_url, stderr_file, stderr_size_bytes, stderr_url }
- 失败：{ command, exit_code, timed_out, working_directory, run_time_ms, stdout, stderr }
- 失败：{ command, exit_code, timed_out, working_directory, run_time_ms, stdout_file, stdout_size_bytes, stdout_url, stderr_file, stderr_size_bytes, stderr_url }

**ask_user**：

- 成功：{ answer }
- 失败：{ }

**search_text**：

- 成功：{ directory, scanned_files, total_matches, results }
- 成功（溢出）：{ directory, scanned_files, total_matches, results_file, results_url, results_size_bytes }
- results 数组元素：{ path, match_count, total_lines, matches }
- matches 数组元素：{ line_number, context }
- context 数组元素：{ line_number, text }

**replace_text**：

- 成功：{ directory, scanned_files, total_replacements, results }
- 成功（溢出）：{ directory, scanned_files, total_replacements, results_file, results_url, results_size_bytes }
- results 数组元素：{ path, replacements, total_lines, changed_lines, ok, size_bytes, modified_time, backup_path }
- changed_lines 数组元素：{ line_number, before, after }

### 3. 提示词清单

#### 3.1 系统提示词

```
你是一个 LLM Agent 智能助手，可以调用 LLM 工具完成任务。
可用工具：run_command（执行命令）、ask_user（询问用户）、read_file（读取文件）、write_file（写入文件）、search_text（搜索文本）、replace_text（替换文本）。

需要用户确认同意或补充信息时，使用 ask_user 提问，不要替用户做重要的选择。
对于关键的外部信息，或者命令执行的效果，使用工具进行确认，不做凭空猜测。
最终回答时，使用和用户提问相同的语言。

为了完成复杂的任务：
1. 可以组合使用可用工具
2. 可以尝试使用系统内的各种命令、软件、组件等
3. 可以尝试编写 shell、python 脚本代码等
4. 可以尝试访问互联网获取需要的数据或软件等

当前日期：{date}
操作系统：{system}
工作目录：{workspace}
本地命令行工具：{local_cli_tools}

可下载文件的保存位置：`/var/tmp/my-llm-agent-downloads/<token>/<文件名>`
可下载文件的链接格式：`https://www.moonlord.cc/service/llm-agent/api/index.php/v1/files/<token>/<URL 编码的文件名>`
用户无法直接访问服务器的文件
因此，需要向用户提供文件时，用 `openssl rand -hex 64` 生成随机 `<token>`，作为临时文件夹，保存到指定位置
然后，按指定的格式拼接，得到下载链接，提供给用户，可以使用 markdown 代码来展示
其它不需要下载的普通的临时文件，放到 `/var/tmp/` 中的 `my-llm-agent-downloads` 文件夹以外的位置
用户上传的文件也保存在上述保存位置，用户消息中会给出服务器路径和下载链接，文本文件可以用 read_file 读取

需要注意，后续的所有操作，都必须严格按照以下规范执行，除非得到用户的额外确认和明确同意：
1. 只允许在当前工程所在文件夹和系统临时文件夹内新增、修改、删除文件，禁止直接访问其它文件夹的文件
2. 禁止执行关机、重启操作，禁止关停重要的应用程序或系统服务
3. 禁止修改当前工程的代码记录。例如禁止执行 Git Commit、Revert 等命令
```

其中 `{date}`、`{system}`、`{workspace}`、`{local_cli_tools}` 为变量替换。  

#### 3.2 工具描述（发送给模型）

| 工具 | 说明 | 参数 | 参数说明 |
| --- | --- | --- | --- |
| `run_command` | 执行 shell 命令，返回退出码、stdout、stderr、耗时和是否超时。实际以 `timeout -k 5 <秒> sh -c <命令>` 方式执行，命令由 sh 解释执行，超时后进程被强制终止。    | `command`  | 要执行的 shell 命令（在工作目录内执行） |
|                                                                            | | `timeout`  | 执行超时时间（单位秒，范围 1-3600，默认 60 秒） |
| `ask_user`    | 向用户提问并等待回答，用户可以从提供的选项列表中选择。            | `question` | 要向用户提出的问题 |
|                                                                            | | `options`  | 提供的选项列表（文本数组，用户可以手动输入或不选） |
| `read_file`   | 读取文本文件，返回文件内容、大小、修改时间、行数。                | `path`     | 读取文件路径（相对工作目录，或绝对路径，文件必须小于 512KB） |
| `write_file`  | 写入文本文件，文件不存在则创建，已存在则覆盖全部内容，并保持原文件的 BOM 和换行符。            | `path`     | 写入文件路径（相对工作目录，或绝对路径） |
|                                                                            | | `content`  | 要写入的文本内容（UTF-8 编码） |
| `search_text` | 在指定目录的文本文件中搜索文本或正则表达式，返回每个匹配的文件、行号和上下文。超过 512KB 的文件跳过。 | `directory` | 搜索目录（相对工作目录，或绝对路径） |
|                                                                            | | `include`   | 包含的文件后缀数组，支持 * 通配符，默认 *（所有文件），如 `["*.php", "*.js"]` |
|                                                                            | | `exclude`   | 排除的文件后缀数组，支持 * 通配符，如 `["*.min.js", "*.map"]` |
|                                                                            | | `source`    | 搜索的文本内容（仅支持单行，不含换行符） |
|                                                                            | | `pattern`   | 搜索模式：text（普通文本）或 regex（正则表达式），默认 text |
|                                                                            | | `context_lines` | 每处匹配前后各显示的上下文行数，默认 2 |
| `replace_text`| 在指定目录的文本文件中批量替换文本或正则表达式，写入前自动备份原文件，并保持原文件的 BOM 和换行符。 | `directory` | 替换目录（相对工作目录，或绝对路径） |
|                                                                            | | `include`   | 包含的文件后缀数组，支持 * 通配符，默认 *（所有文件） |
|                                                                            | | `exclude`   | 排除的文件后缀数组，支持 * 通配符 |
|                                                                            | | `source`    | 要替换的文本内容（仅支持单行，不含换行符） |
|                                                                            | | `pattern`   | 替换模式：text（普通文本）或 regex（正则表达式），默认 text |
|                                                                            | | `replace`   | 替换后的文本 |

#### 3.3 工具执行错误（返回给模型）

**通用**：

- 工具参数不是合法的 JSON 对象
- 未知工具: {name}
- 缺少必填参数: {param}

**read_file**：

- 路径无效
- 目标是目录，不是文件
- 文件不存在
- 文件过大: {size} 字节, 仅支持读取小于 512KB 的文件
- 文件读取失败
- 目标是二进制文件，不支持按文本读取

**write_file**：

- 路径无效
- 目标是目录，不能写入文件
- 备份失败，未写入文件
- 创建目录失败
- 文件写入失败

**run_command**：

- timeout 必须是 1-3600 的整数，当前值: {timeout}
- 启动进程失败
- 执行超时: {timeout} 秒, 进程已终止
- 命令退出码非 0: {exit_code}

**ask_user**：

- options 必须是字符串数组
- 当前非流式请求，不支持向用户提问，请自行决定并说明
- 提问保存失败
- 用户已断开连接
- 用户已取消回答
- 等待用户回答超时

**search_text**：

- 路径无效
- 目录不存在
- 正则表达式无效: {source}
- 文件过大，跳过
- 无法读取文件
- 二进制文件，跳过

**replace_text**：

- 路径无效
- 目录不存在
- 备份失败，未写入文件
- 文件写入失败
