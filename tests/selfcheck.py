#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""classroom-activity-system 静态自检：六场景，无需 PHP 运行时。

用法：
  python tests/selfcheck.py                  运行六场景静态自检
  python tests/selfcheck.py --archive X.Y.Z  幂等归档当前版本（已存在快照则拒绝）

退出码：0 = 全部通过；1 = 存在失败。
"""
import hashlib
import os
import re
import shutil
import sys
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC = os.path.join(ROOT, "src")
DOCS = os.path.join(ROOT, "docs")
RELEASE = os.path.join(ROOT, "releases", "v2.2.0")
ZIP = os.path.join(RELEASE, "classroom-activity-system-v2.2.0.zip")
VERSION = "2.2.0"
SCHEMA_VERSION = "2.0.0"

results = []


def report(name, ok, detail=""):
    results.append((name, ok, detail))
    print("[%s] %s%s" % ("PASS" if ok else "FAIL", name, (" - " + detail) if detail else ""))


def rel(path):
    return os.path.relpath(path, ROOT).replace("\\", "/")


def scenario1():
    """场景1：PHP 与入口文件完整性。"""
    php_files = []
    for dp, _, fn in os.walk(SRC):
        for f in fn:
            if f.endswith(".php"):
                php_files.append(os.path.join(dp, f))
    bad = []
    for p in php_files:
        s = open(p, encoding="utf-8", errors="ignore").read()
        if "<?php" not in s:
            bad.append(rel(p) + ": no php tag")
            continue
        code = ""
        for block in re.findall(r"<\?php(.*?)(?:\?>|$)", s, flags=re.S):
            code += re.sub(r"/\*.*?\*/|//[^\n]*|#.*|'(?:\\.|[^'\\])*'|\"(?:\\.|[^\"\\])*\"", "", block, flags=re.S)
        if code.count("{") != code.count("}"):
            bad.append(rel(p) + ": php brace mismatch")
    for entry in ["index.html", "lesson1.html", "teacher.html", "init.html", "db-guard.js", "receive.php",
                  "api/config.php", "api/schema.php", "api/status.php", "api/init.php", "api/auth.php", "api/manage.php",
                  "config/.htaccess", "config/index.php", "sql/schema.sql"]:
        if not os.path.exists(os.path.join(SRC, entry)):
            bad.append("missing entry: " + entry)
    report("S1 PHP与入口文件完整性", not bad,
           "php_files=%d, issues=%d%s" % (len(php_files), len(bad), (" | " + "; ".join(bad[:5])) if bad else ""))


def scenario2():
    """场景2：相对路径引用可达性（同层 HTML/JS/PHP 的 fetch/require/href）。"""
    missing = []
    checked = 0
    pat = re.compile(r"""(?:fetch|require|include|require_once)\s*\(?\s*['"]([^'"]+\.(?:php|js|html|sql))['"]""", re.I)
    for dp, _, fn in os.walk(SRC):
        for f in fn:
            if not f.endswith((".php", ".html", ".js")):
                continue
            p = os.path.join(dp, f)
            s = open(p, encoding="utf-8", errors="ignore").read()
            for m in pat.findall(s):
                m = m.split("?")[0].lstrip("./")
                if not m or m.startswith("http"):
                    continue
                checked += 1
                cands = [os.path.join(os.path.dirname(p), m), os.path.join(SRC, m)]
                if not any(os.path.exists(c) for c in cands):
                    missing.append(rel(p) + ": " + m)
    report("S2 相对路径可达性", not missing,
           "checked=%d, missing=%d%s" % (checked, len(missing), (" | " + "; ".join(missing[:5])) if missing else ""))


def scenario3():
    """场景3：部署包完整性与源码一致性。"""
    if not os.path.exists(ZIP):
        report("S3 部署包与源码一致性", False, "zip missing")
        return
    try:
        with zipfile.ZipFile(ZIP) as z:
            names = [n for n in z.namelist() if not n.endswith("/")]
            disk = {}
            for dp, _, fn in os.walk(SRC):
                for f in fn:
                    p = os.path.join(dp, f)
                    disk[rel(p).replace("src/", "", 1)] = p
            bad = []
            # 已知合理差异：zip 是部署包（含 上传说明.txt，不含 README.md）；
            # src 是源码包（含 README.md，不含 上传说明.txt）。两者代码文件必须一致。
            zip_only_ok = {"上传说明.txt"}
            src_only_ok = {"README.md"}
            for n in names:
                nk = n.replace("\\", "/")
                p = disk.get(nk)
                if p is None:
                    if nk not in zip_only_ok:
                        bad.append("zip-only: " + n)
                elif hashlib.sha256(z.read(n)).hexdigest() != hashlib.sha256(open(p, "rb").read()).hexdigest():
                    bad.append("diff: " + n)
            for n in disk:
                if n not in names and n not in src_only_ok:
                    bad.append("disk-only: " + n)
            report("S3 部署包与源码一致性", not bad,
                   "entries=%d, src=%d, issues=%d%s" % (len(names), len(disk), len(bad), (" | " + "; ".join(bad[:5])) if bad else ""))
    except zipfile.BadZipFile as e:
        report("S3 部署包与源码一致性", False, "bad zip: " + str(e))


def scenario4():
    """场景4：敏感文件排除。"""
    issues = []
    if os.path.exists(os.path.join(SRC, "config", "db.php")):
        issues.append("config/db.php present")
    gi = os.path.join(ROOT, ".gitignore")
    if not os.path.exists(gi):
        issues.append(".gitignore missing")
    else:
        g = open(gi, encoding="utf-8").read()
        for token in ["config/db.php", "*.zip"]:
            if token not in g:
                issues.append("gitignore missing: " + token)
    pat = re.compile(r"(?:secret_key|api[_-]?key)\s*=\s*['\"][A-Za-z0-9]{24,}['\"]", re.I)
    for dp, _, fn in os.walk(SRC):
        for f in fn:
            if not f.endswith((".php", ".js")):
                continue
            p = os.path.join(dp, f)
            s = open(p, encoding="utf-8", errors="ignore").read()
            for m in pat.findall(s):
                issues.append("possible secret: " + rel(p))
    report("S4 敏感文件排除", not issues,
           "issues=%d%s" % (len(issues), (" | " + "; ".join(issues[:5])) if issues else ""))


def scenario5():
    """场景5：版本号一致性（应用版本 + SCHEMA_VERSION 双轨校验）。"""
    issues = []
    targets = ["README.md", "CHANGELOG.md", "docs/版本总览.md", "docs/AI_HANDOFF.md"]
    for t in targets:
        p = os.path.join(ROOT, t)
        if not os.path.exists(p):
            issues.append("missing: " + t)
        elif VERSION not in open(p, encoding="utf-8", errors="ignore").read():
            issues.append("version mismatch: " + t)
    if os.path.basename(RELEASE) != "v" + VERSION:
        issues.append("release dir mismatch")
    cfg = os.path.join(SRC, "api", "config.php")
    if not os.path.exists(cfg):
        issues.append("api/config.php missing")
    else:
        s = open(cfg, encoding="utf-8").read()
        if "SCHEMA_VERSION" not in s or ("'" + SCHEMA_VERSION + "'") not in s:
            issues.append("SCHEMA_VERSION != " + SCHEMA_VERSION)
    for t in ["docs/版本总览.md", "docs/AI_HANDOFF.md", "CHANGELOG.md"]:
        p = os.path.join(ROOT, t)
        if os.path.exists(p) and SCHEMA_VERSION not in open(p, encoding="utf-8", errors="ignore").read():
            issues.append("schema version not documented: " + t)
    report("S5 版本号一致性", not issues,
           "app=%s schema=%s, issues=%d%s" % (VERSION, SCHEMA_VERSION, len(issues), (" | " + "; ".join(issues[:5])) if issues else ""))


def scenario6():
    """场景6：文档与归档完整性。"""
    required = ["README.md", "CHANGELOG.md", "docs/系统说明书.md", "docs/部署说明.md", "docs/接口说明.md",
                "docs/数据库设计.md", "docs/源码README.md", "docs/上传说明.txt", "docs/AI_HANDOFF.md", "docs/版本总览.md",
                "docs/legacy/index.html", "docs/legacy/lesson1.html", "docs/legacy/teacher.html", "docs/legacy/receive.php"]
    issues = []
    for t in required:
        if not os.path.exists(os.path.join(ROOT, t)):
            issues.append("missing: " + t)
    h = os.path.join(DOCS, "AI_HANDOFF.md")
    if os.path.exists(h):
        s = open(h, encoding="utf-8", errors="ignore").read()
        for section in ["30 秒速览", "业务硬约束", "代码地图", "完整规则", "决策记录",
                        "已知坑", "常见任务 Recipe", "验收清单", "交接清单"]:
            if section not in s:
                issues.append("AI_HANDOFF missing section: " + section)
    for f in ["SHA256SUMS.txt", "功能说明.md", "CHANGELOG.md", "补丁前备份_20261109.zip"]:
        if not os.path.exists(os.path.join(RELEASE, f)):
            issues.append("release missing: " + f)
    report("S6 文档与归档完整性", not issues,
           "issues=%d%s" % (len(issues), (" | " + "; ".join(issues[:6])) if issues else ""))


def scenario_archive(version):
    """幂等归档：同版本快照已存在则拒绝覆盖。"""
    vdir = "v" + version
    target = os.path.join(ROOT, "releases", vdir)
    if os.path.exists(os.path.join(target, "source")) and os.listdir(os.path.join(target, "source")):
        report("S7 归档幂等性", False, "snapshot already exists: " + vdir + " (refuse overwrite)")
        return
    os.makedirs(os.path.join(target, "source"), exist_ok=True)
    os.makedirs(os.path.join(target, "docs"), exist_ok=True)
    for item in os.listdir(SRC):
        s = os.path.join(SRC, item)
        d = os.path.join(target, "source", item)
        if os.path.isdir(s):
            shutil.copytree(s, d, dirs_exist_ok=True)
        else:
            shutil.copy2(s, d)
    for f in ["系统说明书.md", "部署说明.md", "接口说明.md", "数据库设计.md", "AI_HANDOFF.md", "版本总览.md"]:
        s = os.path.join(DOCS, f)
        if os.path.exists(s):
            shutil.copy2(s, os.path.join(target, "docs", f))
    shutil.copy2(os.path.join(ROOT, "CHANGELOG.md"), os.path.join(target, "CHANGELOG.md"))
    with zipfile.ZipFile(os.path.join(target, "classroom-activity-system-" + version + ".zip"), "w", zipfile.ZIP_DEFLATED) as z:
        for dp, _, fn in os.walk(SRC):
            for f in fn:
                p = os.path.join(dp, f)
                z.write(p, rel(p).replace("src/", "", 1))
    lines = []
    for dp, dn, fn in os.walk(target):
        dn.sort(); fn.sort()
        for f in fn:
            if f == "SHA256SUMS.txt":
                continue
            p = os.path.join(dp, f)
            lines.append("%s  %s" % (hashlib.sha256(open(p, "rb").read()).hexdigest(),
                                     os.path.relpath(p, target).replace("\\", "/")))
    with open(os.path.join(target, "SHA256SUMS.txt"), "w", encoding="utf-8", newline="\n") as fh:
        fh.write("\n".join(lines) + "\n")
    report("S7 归档幂等性", True, "created %s, checksums=%d" % (vdir, len(lines)))


def main():
    if len(sys.argv) >= 3 and sys.argv[1] == "--archive":
        scenario_archive(sys.argv[2])
        return 0 if results and results[-1][1] else 1
    print("classroom-activity-system selfcheck v%s (schema %s)" % (VERSION, SCHEMA_VERSION))
    print("ROOT=%s" % ROOT)
    for fn in (scenario1, scenario2, scenario3, scenario4, scenario5, scenario6):
        try:
            fn()
        except Exception as e:
            report(fn.__name__, False, "exception: %r" % e)
    passed = sum(1 for _, ok, _ in results if ok)
    print("\nRESULT: %d/%d PASS" % (passed, len(results)))
    print("NOTE: PHP 语法检查与 Web 启动验证待确认（本机无 PHP/MySQL）")
    return 0 if passed == len(results) else 1


if __name__ == "__main__":
    sys.exit(main())
