# 课堂活动系统

面向小学四、五年级的课堂互动系统。学生端走「学习知识点 → 检测（必须全对）→ 计时提交姓名 → 查看排行榜」，教师端实时查看看板与逐题统计。原生 HTML + ES5 JavaScript + PHP + MySQL，无框架、无构建工具；已针对 Win7 与老版 360 极速浏览器做 ES5 兼容。

## 技术栈

- 前端：原生 HTML + CSS + ES5 JS（`fetch` 有 XHR 兜底）
- 后端：PHP 7.0+（`mysqli` 扩展）、MySQL 5.6+
- 服务器：宝塔面板（Nginx/Apache），代码部署在 `uploads/` 子目录
- 学生机：Win7 + 老版 360 极速浏览器（兼容性约束的主要来源）

## 快速开始

1. 将 `src/` 下全部内容上传到站点子目录（例如 `uploads/`），确保 4 个 HTML + `receive.php` + `db-guard.js` 在同一层。
2. 确认 `config/` 可写（755、属主 www）；Nginx 需加 `location ^~ /config/ { deny all; }`。
3. 访问 `init.html`，填数据库连接信息 → 测试连接 → 开始初始化。
4. 成功后打开一次 `teacher.html` 确认可登录（默认口令 `admin123`，立即修改），**然后从服务器删除 `init.html`**。

> 直接双击 HTML 用 `file://` 打开跑不通：`fetch` 会被拦截，`.php` 不会执行。
> 应用版本 `2.2.0`；数据库结构版本 `SCHEMA_VERSION=2.0.0`（保持不变）。

## 目录结构

| 路径 | 用途 |
| --- | --- |
| `src/` | 可部署 Web 根（页面、接口、配置模板、SQL） |
| `docs/` | 系统说明书、部署/接口/数据库设计、AI 接管文档、版本总览、`legacy/` 旧版归档 |
| `tests/` | 静态自检脚本 |
| `releases/` | 版本归档（源码/文档快照、校验和、部署包） |

## 文档索引

- [系统说明书](docs/系统说明书.md) — 项目现状、需求与决策（自包含，优先阅读）
- [使用说明](docs/部署说明.md) — 部署、初始化、验收、排错、Win7 兼容
- [接口说明](docs/接口说明.md) / [数据库设计](docs/数据库设计.md)
- [源码说明](docs/源码README.md) / [上传说明](docs/上传说明.txt)
- [AI 接管文档](docs/AI_HANDOFF.md) — 零上下文 AI 的入口与完整规则
- [版本总览](docs/版本总览.md) / [CHANGELOG.md](CHANGELOG.md)

## 自检

```bash
python tests/selfcheck.py
```

本机如无 PHP/MySQL，运行时验证项在 `docs/AI_HANDOFF.md` 中标注为「待确认」。

## 版本

当前应用版本 `2.2.0`（2026-11-10）。数据库结构版本 `2.0.0`，由代码常量 `SCHEMA_VERSION` 锁定。
