# AI 接管文档

> 适用对象：零上下文的 AI 或新维护者。目标：30 分钟内定位入口、构建、运行、测试。
> 本文档基于 2026-12-02 对旧项目 `D:\Workbuddy\课堂活动系统` 的实际勘察生成；运行时相关结论本机无法验证，已标注「待确认」。

## 0. 30 秒速览

- **项目**：课堂活动系统 — 小学四、五年级「鼠标+键盘+打字」课堂互动系统。学生端学习→检测（必须全对）→计时提交→排行榜；教师端实时看板。
- **技术栈**：原生 HTML + ES5 JS（无框架）、PHP 7.0+（`mysqli`）、MySQL 5.6+、宝塔面板；学生机 Win7 + 老版 360 极速浏览器。
- **Web 根**：`src/`。4 个 HTML + `receive.php` + `db-guard.js` 必须同一层，部署在 `uploads/` 子目录，全站相对路径无前导斜杠。
- **入口**：课程导航 `src/index.html`；学生端 `src/lesson1.html`；教师看板 `src/teacher.html`（需口令）；初始化 `src/init.html`（成功后从服务器删除）。
- **初始化**：填 6 项数据库连接 → 测试连接 → 自动建库建 3 张表 → 写 `config/db.php`（权限 600）。
- **构建**：无构建系统；部署包为 `src/` 内容的 zip。
- **运行**：Web 根 + `config/` 可写 + 初始化向导（本机未验证，待确认）。
- **测试**：`python tests/selfcheck.py`（六场景静态自检）。
- **版本**：应用 `2.2.0`（2026-11-10）；数据库结构 `SCHEMA_VERSION=2.0.0` 独立锁定。
- **硬约束**：**改代码前必须先获用户批准**；连接失败整页遮罩禁止操作；`config/db.php` 禁止入库。

## 1. 文档来源与差异说明

本项目旧文档质量较高，判定为**部分可用（接近可用）**，全部保留迁移，本文档只补缺口、不重复。

| 文档 | 判定 | 处理 |
| --- | --- | --- |
| `系统说明书.md`（旧，38KB） | 部分可用 | 迁移为 `docs/系统说明书.md` 原样保留；覆盖现状、角色、目录、数据库、需求与决策、协作约定、Win7 兼容 |
| `v2.0/源码/README.md` | 部分可用 | 迁移为 `docs/源码README.md`；覆盖 v1→v2 对比、目录、数据表、快速验证、v2.1/v2.2 变更 |
| `v2.0/源码/docs/部署说明.md`（15KB） | 部分可用 | 迁移为 `docs/部署说明.md`；覆盖环境、上传、权限、初始化、验收、排错、Win7、v2.1/v2.2 |
| `接口说明.md` / `数据库设计.md` | 可用 | 迁移为 `docs/接口说明.md`、`docs/数据库设计.md` |
| `部署/上传说明.txt` | 可用 | 迁移为 `docs/上传说明.txt` |
| 缺口：集中速览、统一验收清单、版本策略与发布流程、结构化决策记录、结构化已知坑、AI 接管入口 | — | 由本文档与 `docs/版本总览.md`、`CHANGELOG.md` 补齐 |

**差异**：旧说明书头部写「当前版本 v2.1」，已过时（代码与文档均含 v2.2 内容）；以 `CHANGELOG.md` 的 `2.2.0` 为准。

## 2. 业务硬约束（不能改 / 改前必须确认）

1. **改代码前必须先获用户明确批准**（项目自带协作约定，与用户长期要求一致）。梳理需求阶段回复越短、每次只给一条；用户说「生成代码」或点名条目后才动手。未实机联调的改动必须如实说明。
2. **数据库状态守卫是硬门槛**：`db-guard.js` 检测失败时整页遮罩、禁止操作，避免成绩丢失；数据库恢复后每 10 秒自动重连。**只有连接成功才放行**，不要绕过。
3. **版本双轨制**：应用版本 `2.2.0`（文档层）；`SCHEMA_VERSION = '2.0.0'`（`src/api/config.php`）是数据库结构版本，**不要改**，否则已有库 `settings.schema_version` 不匹配。
4. **路径与层级**：全站不带前导斜杠的相对路径（部署在 `uploads/` 子目录）；4 个 HTML + `receive.php` + `db-guard.js` 必须同一层；`api/`、`config/`、`sql/` 是子目录。不要改成绝对路径。
5. **配置安全**：`config/db.php` 运行时生成，含数据库密码（权限 600），**禁止入库、禁止打包外发**；重新初始化就删掉它再打开 `init.html`。
6. **教师口令**：默认 `admin123`（sha256+salt，存 `settings.teacher_password`），登录后必须修改；学生端零门槛，`receive.php?action=board` 不拦（排行榜要用）。
7. **初始化幂等**：只执行 `CREATE DATABASE IF NOT EXISTS` 与 `CREATE TABLE IF NOT EXISTS`，**不会清空已有数据**；重复初始化安全。
8. **建表唯一真实来源**：`src/api/schema.php`；`sql/schema.sql` 是同一份脚本的手工导入版。改表结构两处同步，并重新评估 `SCHEMA_VERSION`。
9. **防重复提交**：前端提交锁 + 服务端 15 秒去重（返回 `dedup:true`），不要放宽；正常再次测试需重走学习流程，不会误伤。
10. **Win7 兼容**：ES5 补丁内联在各 HTML `<head>`（标记 `OLD_BROWSER_COMPAT` / `BUILD_20261109C`），不新增文件；`querySelectorAll(...).forEach` 已改 `eachNode()`；不要引入 ES6+ API。
11. **上线收尾**：初始化成功后从服务器删除 `init.html`；Nginx 必须加 `location ^~ /config/ { deny all; }`。
12. **版本只增不改**：禁止覆盖 `releases/vX.Y.Z/`；归档脚本同版本已存在时报错退出。
13. **旧项目零改动**：`D:\Workbuddy\课堂活动系统` 保持原样作为回退源。

## 3. 代码地图

```
classroom-activity-system/
├── README.md / CHANGELOG.md / .gitignore
├── src/                         Web 根（代码与旧源码逐字节一致）
│   ├── index.html               课程导航页
│   ├── lesson1.html             第一课 · 学生端单页应用（含 ES5 补丁）
│   ├── teacher.html             教师看板（含登录遮罩）
│   ├── init.html                初始化向导（成功后从服务器删除）
│   ├── db-guard.js              全站数据库连接状态守卫与遮罩
│   ├── receive.php              业务接口：check / board / submit / status
│   ├── api/
│   │   ├── config.php           公共库：配置读写、mysqli 连接、状态探测、SCHEMA_VERSION、JSON 输出
│   │   ├── schema.php           三张表建表语句（唯一真实来源）
│   │   ├── status.php           数据库连接状态接口
│   │   ├── init.php             初始化：status / test / run
│   │   ├── auth.php             教师看板登录（v2.1 新增）
│   │   └── manage.php           删除学生（v2.2 新增）
│   ├── config/                  .htaccess + index.php；db.php 运行时生成
│   └── sql/schema.sql           手工导入版建表脚本
├── docs/
│   ├── 系统说明书.md（旧，38KB，原样迁移）
│   ├── 部署说明.md / 接口说明.md / 数据库设计.md（迁移）
│   ├── 源码README.md / 上传说明.txt（迁移）
│   ├── AI_HANDOFF.md / 版本总览.md
│   └── legacy/                  V1.0 旧版 4 文件 + 空 data（历史回退/成绩迁移参考）
├── tests/selfcheck.py           六场景静态自检
└── releases/v2.2.0/             source/ docs/ SHA256SUMS 功能说明 + 部署包 + 补丁前备份（不入库）
```

### 三张表

`students`（自增主键→学号 `S0001`、`grade`/`class_no`/`name`/`birth`/`uniq_key`）、`submissions`（每次提交一条，`quiz_json` 含首次检测与逐题数据）、`settings`（`app_name`/`schema_version`/`init_time`/`teacher_password`）。

### 调用链

页面 fetch（相对路径）→ `receive.php` 或 `api/*.php` → `api/config.php`（读 `config/db.php`、mysqli 连接）→ MySQL；`db-guard.js` 每 10 秒轮询 `api/status.php`，失败则整页遮罩。

## 4. 完整规则（构建 / 运行 / 测试）

### 4.1 构建

- **无构建系统**。部署包 = `src/` 内容的 zip（`releases/v2.2.0/classroom-activity-system-v2.2.0.zip`，与旧 `部署/部署.zip` 逐字节一致）。
- 归档脚本：`python tests/selfcheck.py --archive X.Y.Z`，幂等（同版本快照已存在则拒绝覆盖）。

### 4.2 运行（待确认：本机无 PHP/MySQL，以下命令未在真实环境复跑）

```bash
# 1. 将 src/ 全部内容上传到站点子目录（如 uploads/），四 HTML + receive.php + db-guard.js 同层
# 2. config/ 权限 755、属主 www；Nginx 加 location ^~ /config/ { deny all; }
# 3. PHP 7.0+ 启用 mysqli；MySQL 5.6+
# 4. 浏览器访问 init.html → 填 6 项 → 测试连接 → 开始初始化
# 5. 打开 teacher.html 确认登录（默认 admin123）→ 修改口令 → 从服务器删除 init.html
# 本地快速验证（需 PHP/MySQL）：cd src && php -S 0.0.0.0:8080 → 访问 init.html
```

**验收清单**（来自旧部署说明）：① 首页顶部绿色状态条显示 MySQL 版本；② 教师看板无遮罩、2 秒读到数据；③ 学生走完提交后排行榜出现记录；④ 看板数据对得上；⑤ 临时停 MySQL → 红色遮罩无法操作，重启后 10 秒内恢复。

### 4.3 测试

```bash
python tests/selfcheck.py
```

六场景：① PHP 与入口完整性 ② 相对路径引用可达 ③ 部署包与源码一致 ④ 敏感文件排除 ⑤ 版本号一致性（应用 2.2.0 + SCHEMA 2.0.0） ⑥ 文档与归档完整性。预期 `6/6 PASS`。本机无 PHP 时运行时验证标注「待确认」。

## 5. 决策记录

| # | 决策 | 依据 | 默认值 | 风险 |
| --- | --- | --- | --- | --- |
| 1 | 项目名/仓库名 `classroom-activity-system` | 项目实质推导，英文小写连字符 | 同上 | 与现有 6 仓库无同名（已确认） |
| 2 | 应用版本 `2.2.0`，`SCHEMA_VERSION` 保持 `2.0.0` | README/部署说明/接口说明 v2.2 章节 + 代码日期 2026-11-10；schema 由常量锁定 | 2.2.0 / 2.0.0 | 旧说明书头部写 v2.1，已过时 |
| 3 | `src/` 作为 Web 根，零路径适配 | 全站相对路径，`__DIR__` 推导 | 原样复制 | 低 |
| 4 | V1.0 放入 `docs/legacy/` | 历史回退与旧成绩迁移参考；消费者是维护者/AI | `docs/legacy/` | 低 |
| 5 | 补丁前备份 zip 一并归档 | 46KB，历史快照有回退价值 | `releases/v2.2.0/` | 低 |
| 6 | 文档计划：部分可用 → 全量迁移 + 补缺口 | 旧文档质量高，但缺集中速览/决策表/版本策略 | 新生成 `AI_HANDOFF.md` | 低 |
| 7 | 运行时验证降级为静态自检 | 本机无 PHP/MySQL | 静态 6 场景 + 标注待确认 | 中：需在有 PHP 环境复跑 |
| 8 | 仓库私有、中文描述、个人账号 `wainiyc` | 用户确认稿；github-pat 连接器 | 私有 / 个人 | 低 |
| 9 | 自检脚本复用框架适配 | 用户确认 | 6 场景，版本 2.2.0 | 低 |

## 6. 已知坑

1. **改代码前须批准**（U0/协作约定）：未经明确同意不要修改任何文件，包括部署包与工作副本。
2. **`api/` 漏传**：从 V1.0 升级时必须新建 `api/`，否则 `receive.php` Fatal error；状态条一直「状态接口不可用」多半是 `api/` 没传全或 Nginx 没把 .php 交给 PHP-FPM。
3. **浏览器缓存**：改了没效果先 `Ctrl+F5`；Win7 排查还要 `Ctrl+U` 搜 `BUILD_20261109C` 确认文件已更新。
4. **默认口令**：教师看板默认 `admin123`，登录后必须改；忘记可在 phpMyAdmin 删 `settings.teacher_password` 行回退默认。
5. **`config/` 权限**：初始化报「配置文件写入失败」即权限/属主不对（需 755、www）。
6. **Win7 老浏览器**：地址栏必须是闪电（极速模式），不能是 e（兼容模式/IE 内核）；`gap` 属性不支持导致间距略挤但不影响功能。
7. **V1.0 旧成绩未迁移**：`docs/legacy/` 里 `data/*.txt` 保留，需要导入须另做工具。
8. **删除学生不可恢复**：v2.2 删除走事务，操作前先备份数据库；学号自增不重用，删除后可能跳号。
9. **同名学生规则**：首次提交没带生日、后来想带会被拒绝；看板暂无合并入口，可用删除功能清理误提交。
10. **`file://` 打不开**：必须经 Web 服务器执行 PHP；`python3 -m http.server` 也不行（不执行 PHP）。
11. **本机验证缺口**：无 PHP/MySQL，`php -l` 与 Web 启动未完成，标注待确认。

## 7. 常见任务 Recipe

| 任务 | 步骤 |
| --- | --- |
| 新增课程 | `index.html` 注释模板预留了位置；用 `activity` 字段区分课程，学生端复制 `lesson1.html` 改造 |
| 改教师口令 | 看板右上角「修改口令」，或 phpMyAdmin 删 `settings.teacher_password` 行回退默认 |
| 删除误提交学生 | 看板「操作」列 → 删除（二次确认，事务删除，不可恢复） |
| 备份成绩 | 宝塔「数据库 → 备份」设每周自动备份，导出文件另存；整学期成绩都在库里 |
| 重新初始化 | 删除服务器 `config/db.php` → 打开 `init.html`；不会清空已有数据 |
| 新增知识点统计口径 | `teacher.html` 本地重算逻辑 + `receive.php` 的 `quiz_json` 结构，注意「只取首次完整检测」口径 |
| 发布新版本 | 先获用户批准 → 更新 CHANGELOG/版本总览/本文档版本号 → `python tests/selfcheck.py --archive X.Y.Z` → 跑自检 → 提交推送 |
| 接手检查 | 读本文件 0–2 节 + `docs/系统说明书.md` → 跑 `python tests/selfcheck.py` → 核对 `docs/部署说明.md` |

## 8. 验收清单

- [x] `src/` 代码与旧 `v2.0/源码` 逐字节一致（15 文件，另 1 个占位）
- [x] 部署包 16 项与旧部署目录逐字节一致
- [x] `docs/AI_HANDOFF.md` 存在且覆盖 9 个必备章节
- [x] 旧说明文档全部迁移并给出可用性判定与缺口
- [x] 六场景静态自检可执行（结果见执行报告）
- [ ] PHP 语法与 Web 启动验证（待确认：本机无 PHP/MySQL）
- [x] 应用版本 `2.2.0` 与 `SCHEMA_VERSION=2.0.0` 交叉校验一致
- [x] `config/db.php`、`*.zip` 已由 `.gitignore` 排除
- [x] 归档目录 `releases/v2.2.0/` 已生成且含校验和
- [x] 旧项目基线校验和未变

## 9. 交接清单

- [x] 项目目标、技术栈、目录地图、模块职责已记录
- [x] 构建/运行/测试命令及预期结果已记录（运行时待确认）
- [x] 改代码前须批准、未实机联调须声明的协作约定已显化
- [x] 业务硬约束、已知坑、不能改的地方已记录
- [x] 版本策略（应用版本 vs schema 版本）与发布流程已记录
- [x] 决策记录（依据/默认值/风险）已记录
- [ ] 接手人需在具备 PHP 7.x + MySQL 的环境复跑 §4.2 验收清单 5 项，回填验证结果
