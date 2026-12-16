#!/usr/bin/env python3
"""
WP Agent Hub — Auditoria Leve de QA (FinOps R$ 0,00 / Zero Dependencias Externas)

Camadas verificadas:
  1. Zero Segredos & Higiene Git (.env*, chaves/tokens, dados pessoais)
  2. Sintaxe & Qualidade PHP (php -l, ABSPATH, permission_callback, wp_insert_post, HTML inline do Admin)
  3. Validacao JSON & Markdown (sintaxe JSON, links relativos quebrados, WARN para caminhos locais Windows)
  4. Auditoria HTML/CSS/JS, Links, SEO Basico e Acessibilidade (pronta para templates e aistudio-frontend/)
  5. Testes Unitarios Leves em PHP CLI (scripts/test-wp-stubs.php)
"""

from __future__ import annotations

import json
import os
import re
import shutil
import subprocess
import sys
from html.parser import HTMLParser
from pathlib import Path
from typing import Dict, List, Optional, Set, Tuple

REPO_ROOT = Path(__file__).resolve().parent.parent

SKIP_DIRS = {".git", "node_modules", "vendor", "__pycache__", ".venv"}
TEXT_EXTS = {
    ".php", ".py", ".sh", ".md", ".json", ".html", ".htm", ".css", ".js",
    ".mjs", ".cjs", ".txt", ".yml", ".yaml", ".xml", ".svg",
}

results: List[Tuple[str, str, str]] = []  # (status: PASS|WARN|FAIL, layer, message)


def record(status: str, layer: str, message: str) -> None:
    results.append((status, layer, message))
    tag = f"[{status}]"
    print(f"{tag:<6} [{layer}] {message}")


def get_tracked_or_all_files() -> List[Path]:
    try:
        proc = subprocess.run(
            ["git", "ls-files", "-z"],
            cwd=REPO_ROOT,
            capture_output=True,
            check=True,
        )
        raw = proc.stdout.decode("utf-8", errors="replace")
        tracked = [REPO_ROOT / p for p in raw.split("\0") if p]
        untracked_proc = subprocess.run(
            ["git", "ls-files", "--others", "--exclude-standard", "-z"],
            cwd=REPO_ROOT,
            capture_output=True,
            check=True,
        )
        raw_u = untracked_proc.stdout.decode("utf-8", errors="replace")
        untracked = [REPO_ROOT / p for p in raw_u.split("\0") if p]
        combined = sorted({p for p in tracked + untracked if p.is_file()})
        return combined
    except Exception:
        out: List[Path] = []
        for root, dirs, files in os.walk(REPO_ROOT):
            dirs[:] = [d for d in dirs if d not in SKIP_DIRS]
            for name in files:
                out.append(Path(root) / name)
        return sorted(out)


def rel(path: Path) -> str:
    return path.relative_to(REPO_ROOT).as_posix()


def check_secrets_and_hygiene(files: List[Path]) -> None:
    layer = "SEGREDOS"
    forbidden_names = re.compile(r"(^|/)\.env(\..+)?$|\.(pem|key|p12|pfx|sql|bak|log)$", re.IGNORECASE)
    bad_files = [rel(f) for f in files if forbidden_names.search(rel(f))]
    if bad_files:
        for bf in bad_files:
            record("FAIL", layer, f"Arquivo sensivel/temporario presente no workspace rastreavel: {bf}")
    else:
        record("PASS", layer, "Nenhum arquivo .env*, chave privada, dump SQL ou log rastreavel encontrado.")

    # Padroes de segredos montados sem literais completos para evitar falso positivo no proprio auditor
    secret_patterns = [
        ("Asaas API Key", re.compile(r"\$aact" + r"_[A-Za-z0-9_=.-]{12,}")),
        ("GitHub Token", re.compile(r"(?:ghp|gho|ghu|ghs|ghr)" + r"_[A-Za-z0-9]{20,}")),
        ("GitHub Fine-Grained Token", re.compile(r"github_pat" + r"_[A-Za-z0-9_]{20,}")),
        ("OpenAI-like Key", re.compile(r"\bsk" + r"-[A-Za-z0-9]{24,}")),
        ("Google API Key", re.compile(r"\bAIza" + r"[0-9A-Za-z_-]{30,}")),
        ("Private Key Header", re.compile(r"-----BEGIN " + r"(?:RSA |EC |OPENSSH )?PRIVATE KEY-----")),
    ]
    personal_pattern = re.compile(r"\bFAMILIA\b", re.IGNORECASE)

    leaks_found = 0
    for f in files:
        rpath = rel(f)
        if f.suffix.lower() not in TEXT_EXTS:
            continue
        try:
            content = f.read_text(encoding="utf-8", errors="ignore")
        except OSError:
            continue

        for label, pat in secret_patterns:
            if pat.search(content):
                record("FAIL", layer, f"Possivel segredo ({label}) detectado em {rpath}")
                leaks_found += 1

        if rpath not in {"AGENTS.md", "scripts/qa-check.py"} and personal_pattern.search(content):
            record("FAIL", layer, f"Referencia proibida a dados pessoais detectada em {rpath}")
            leaks_found += 1

    if leaks_found == 0:
        record("PASS", layer, f"Varredura de segredos e dados pessoais limpa em {len(files)} arquivos.")


def check_php_files(files: List[Path]) -> None:
    layer = "PHP"
    php_files = [f for f in files if f.suffix.lower() == ".php"]
    if not php_files:
        record("WARN", layer, "Nenhum arquivo PHP encontrado.")
        return

    php_bin = shutil.which("php")
    if not php_bin:
        record("FAIL", layer, "Binario php CLI nao encontrado no ambiente.")
        return

    syntax_errors = 0
    for f in php_files:
        proc = subprocess.run([php_bin, "-l", str(f)], capture_output=True, text=True)
        if proc.returncode != 0:
            record("FAIL", layer, f"Erro de sintaxe PHP em {rel(f)}: {proc.stderr.strip() or proc.stdout.strip()}")
            syntax_errors += 1
    if syntax_errors == 0:
        record("PASS", layer, f"Sintaxe PHP validada (php -l) em {len(php_files)} arquivos.")

    wp_php_files = [f for f in php_files if not rel(f).startswith("scripts/")]
    dangerous_fn = re.compile(r"\b(eval|shell_exec|passthru|system|proc_open)\s*\(")

    quality_issues = 0
    for f in wp_php_files:
        rpath = rel(f)
        content = f.read_text(encoding="utf-8", errors="ignore")

        if "defined( 'ABSPATH' )" not in content and "defined('ABSPATH')" not in content:
            record("FAIL", layer, f"Guard ABSPATH ausente em {rpath}")
            quality_issues += 1

        if dangerous_fn.search(content):
            record("FAIL", layer, f"Funcao PHP perigosa detectada em {rpath}")
            quality_issues += 1

        # Cada register_rest_route deve possuir permission_callback
        routes = list(re.finditer(r"register_rest_route\s*\(", content))
        perm_cbs = list(re.finditer(r"['\"]permission_callback['\"]\s*=>", content))
        if len(routes) != len(perm_cbs):
            record(
                "FAIL",
                layer,
                f"Contagem divergente entre register_rest_route ({len(routes)}) e permission_callback ({len(perm_cbs)}) em {rpath}",
            )
            quality_issues += 1

        # wp_insert_post deve passar $wp_error = true
        for match in re.finditer(r"wp_insert_post\s*\((.*?)\);", content, re.DOTALL):
            call_body = match.group(1)
            if not re.search(r",\s*true\s*$", call_body):
                record("FAIL", layer, f"wp_insert_post sem segundo parametro true (WP_Error) em {rpath}")
                quality_issues += 1

    if quality_issues == 0:
        record("PASS", layer, f"Regras de qualidade WP PHP (ABSPATH, permission_callback, wp_insert_post, funcoes seguras) aprovadas em {len(wp_php_files)} plugins/mu-plugins.")

    # Auditoria do HTML inline do painel WP Admin em agent-hub-core.php
    core_file = REPO_ROOT / "plugins/agent-hub-core/agent-hub-core.php"
    if core_file.is_file():
        core_src = core_file.read_text(encoding="utf-8", errors="ignore")
        fn_match = re.search(r"function\s+agent_hub_render_admin_page\s*\(\)\s*\{.*", core_src, re.DOTALL)
        if fn_match:
            admin_src = fn_match.group(0)
            html_layer = "HTML-ADMIN"
            admin_ok = True
            if re.search(r'type="password"[^>]*value="\s*\.\s*esc_attr\s*\(\s*\$asaas_key', admin_src):
                record("FAIL", html_layer, "Campo de senha em agent_hub_render_admin_page ecoa a chave real no HTML.")
                admin_ok = False
            if 'autocomplete="new-password"' not in admin_src:
                record("FAIL", html_layer, 'Campo de senha em agent_hub_render_admin_page sem autocomplete="new-password".')
                admin_ok = False
            if 'role="presentation"' not in admin_src:
                record("FAIL", html_layer, 'Tabela form-table em agent_hub_render_admin_page sem role="presentation".')
                admin_ok = False
            if 'scope="row"' not in admin_src:
                record("FAIL", html_layer, 'Cabecalhos <th> em agent_hub_render_admin_page sem scope="row".')
                admin_ok = False

            labels = set(re.findall(r'<label\s+for="([^"]+)"', admin_src))
            ids = set(re.findall(r'<(?:input|select|textarea)\b[^>]*\bid="([^"]+)"', admin_src))
            missing_labels = ids - labels
            if not ids or missing_labels:
                record("FAIL", html_layer, f"Controles de formulario sem <label for> associado no WP Admin: {sorted(missing_labels)}")
                admin_ok = False
            if admin_ok:
                record("PASS", html_layer, f"HTML inline do painel WP Admin validado ({len(ids)} controles com <label for>, scope=row, sem eco de segredo).")


def check_json_and_markdown(files: List[Path]) -> None:
    json_layer = "JSON"
    json_files = [f for f in files if f.suffix.lower() == ".json"]
    json_ok = True
    for f in json_files:
        try:
            json.loads(f.read_text(encoding="utf-8"))
        except Exception as exc:
            record("FAIL", json_layer, f"JSON invalido em {rel(f)}: {exc}")
            json_ok = False
    if json_files and json_ok:
        record("PASS", json_layer, f"Sintaxe JSON valida em {len(json_files)} arquivo(s).")

    md_layer = "DOCS"
    md_files = [f for f in files if f.suffix.lower() == ".md"]
    link_re = re.compile(r"!?\[[^\]]*\]\(([^)]+)\)")
    broken_links = 0
    for f in md_files:
        text = f.read_text(encoding="utf-8", errors="ignore")
        for m in link_re.finditer(text):
            target = m.group(1).strip().split()[0]
            if not target or target.startswith(("#", "http://", "https://", "mailto:", "file://")):
                continue
            target_path = target.split("#", 1)[0].split("?", 1)[0]
            resolved = (f.parent / target_path).resolve()
            if not resolved.exists():
                record("FAIL", md_layer, f"Link relativo quebrado em {rel(f)}: {target}")
                broken_links += 1
    if broken_links == 0:
        record("PASS", md_layer, f"Links relativos verificados sem quebras em {len(md_files)} arquivos Markdown.")

    # WARN informativo para caminhos absolutos Windows (portabilidade)
    win_path_re = re.compile(r"\b[A-Za-z]:[/\\][^\s\"'`]+")
    for f in files:
        if f.suffix.lower() not in {".json", ".md"}:
            continue
        text = f.read_text(encoding="utf-8", errors="ignore")
        matches = win_path_re.findall(text)
        if matches:
            record("WARN", "PORTABILIDADE", f"Caminho absoluto Windows preservado em {rel(f)} ({matches[0]}) — nao portavel em Linux/CI.")


class FrontendHTMLAuditor(HTMLParser):
    def __init__(self) -> None:
        super().__init__()
        self.has_doctype = False
        self.html_lang: Optional[str] = None
        self.has_charset = False
        self.has_viewport = False
        self.has_meta_description = False
        self.in_title = False
        self.title_text = ""
        self.h1_count = 0
        self.imgs_missing_alt: List[str] = []
        self.label_fors: Set[str] = set()
        self.controls: List[Tuple[str, Optional[str], Optional[str], Optional[str]]] = []
        self.relative_refs: List[str] = []

    def handle_decl(self, decl: str) -> None:
        if decl.strip().lower().startswith("doctype html"):
            self.has_doctype = True

    def handle_starttag(self, tag: str, attrs_list: List[Tuple[str, Optional[str]]]) -> None:
        tag = tag.lower()
        attrs: Dict[str, Optional[str]] = {k.lower(): v for k, v in attrs_list}

        if tag == "html":
            self.html_lang = attrs.get("lang")
        elif tag == "meta":
            if "charset" in attrs:
                self.has_charset = True
            name = (attrs.get("name") or "").lower()
            if name == "viewport" and (attrs.get("content") or "").strip():
                self.has_viewport = True
            if name == "description" and (attrs.get("content") or "").strip():
                self.has_meta_description = True
        elif tag == "title":
            self.in_title = True
        elif tag == "h1":
            self.h1_count += 1
        elif tag == "img":
            if "alt" not in attrs:
                self.imgs_missing_alt.append(attrs.get("src") or "<sem-src>")
        elif tag == "label":
            if attrs.get("for"):
                self.label_fors.add(attrs["for"] or "")
        elif tag in {"input", "select", "textarea"}:
            itype = (attrs.get("type") or "").lower()
            if tag == "input" and itype in {"hidden", "submit", "button", "reset", "image"}:
                pass
            else:
                self.controls.append((tag, attrs.get("id"), attrs.get("name"), attrs.get("aria-label")))

        for attr_name in ("href", "src"):
            val = (attrs.get(attr_name) or "").strip()
            if val and not val.startswith(("#", "http://", "https://", "mailto:", "tel:", "data:", "javascript:", "//")):
                self.relative_refs.append(val)

    def handle_endtag(self, tag: str) -> None:
        if tag.lower() == "title":
            self.in_title = False

    def handle_data(self, data: str) -> None:
        if self.in_title:
            self.title_text += data


def check_frontend_templates(files: List[Path]) -> None:
    layer = "TEMPLATES"
    html_files = [f for f in files if f.suffix.lower() in {".html", ".htm"}]
    css_files = [f for f in files if f.suffix.lower() == ".css"]
    js_files = [f for f in files if f.suffix.lower() in {".js", ".mjs", ".cjs"}]

    if not html_files and not css_files and not js_files:
        record(
            "PASS",
            layer,
            "0 arquivos HTML/CSS/JS encontrados neste repositorio — auditor de templates, links, SEO basico e A11y ativo e pronto para aistudio-frontend/.",
        )
        return

    for f in html_files:
        rpath = rel(f)
        auditor = FrontendHTMLAuditor()
        auditor.feed(f.read_text(encoding="utf-8", errors="ignore"))
        issues: List[str] = []
        if not auditor.has_doctype:
            issues.append("falta <!DOCTYPE html>")
        if not auditor.html_lang:
            issues.append("falta atributo lang em <html>")
        if not auditor.has_charset:
            issues.append("falta <meta charset>")
        if not auditor.has_viewport:
            issues.append("falta <meta name='viewport'>")
        if not auditor.title_text.strip():
            issues.append("falta <title> preenchido")
        if not auditor.has_meta_description:
            issues.append("falta <meta name='description'>")
        if auditor.h1_count != 1:
            issues.append(f"esperado 1 <h1>, encontrado {auditor.h1_count}")
        if auditor.imgs_missing_alt:
            issues.append(f"{len(auditor.imgs_missing_alt)} <img> sem atributo alt")
        for tag, cid, cname, aria in auditor.controls:
            if not aria and (not cid or cid not in auditor.label_fors):
                issues.append(f"<{tag} name='{cname or ''}'> sem <label for> ou aria-label")
        for ref in auditor.relative_refs:
            clean_ref = ref.split("#", 1)[0].split("?", 1)[0]
            if clean_ref and not (f.parent / clean_ref).resolve().exists():
                issues.append(f"link/asset relativo quebrado: {ref}")

        if issues:
            record("FAIL", layer, f"HTML/SEO/A11y falhou em {rpath}: " + "; ".join(issues))
        else:
            record("PASS", layer, f"HTML/SEO/A11y/links aprovados em {rpath}.")

    for f in css_files:
        rpath = rel(f)
        content = f.read_text(encoding="utf-8", errors="ignore")
        if content.count("{") != content.count("}"):
            record("FAIL", layer, f"Chaves desbalanceadas no CSS {rpath}.")
        else:
            record("PASS", layer, f"CSS basico valido em {rpath}.")

    node_bin = shutil.which("node")
    for f in js_files:
        rpath = rel(f)
        if not node_bin:
            record("WARN", layer, f"node nao disponivel para validar sintaxe de {rpath}.")
            continue
        proc = subprocess.run([node_bin, "--check", str(f)], capture_output=True, text=True)
        if proc.returncode != 0:
            record("FAIL", layer, f"Erro de sintaxe JS em {rpath}: {proc.stderr.strip()}")
        else:
            record("PASS", layer, f"Sintaxe JS valida (node --check) em {rpath}.")


def run_php_unit_tests() -> None:
    layer = "TESTES-PHP"
    test_script = REPO_ROOT / "scripts/test-wp-stubs.php"
    if not test_script.is_file():
        record("FAIL", layer, "Arquivo scripts/test-wp-stubs.php nao encontrado.")
        return

    php_bin = shutil.which("php")
    if not php_bin:
        record("FAIL", layer, "Binario php CLI nao encontrado para rodar testes.")
        return

    proc = subprocess.run([php_bin, str(test_script)], cwd=REPO_ROOT, capture_output=True, text=True)
    for line in proc.stdout.splitlines():
        if line.strip():
            print(f"       {line}")
    if proc.stderr.strip():
        for line in proc.stderr.splitlines():
            print(f"  ERR  {line}")

    if proc.returncode == 0:
        record("PASS", layer, "Suite de testes unitarios PHP CLI concluida com sucesso.")
    else:
        record("FAIL", layer, f"Suite de testes PHP CLI falhou (exit code {proc.returncode}).")


def main() -> int:
    print("=== WP Agent Hub — QA Check (FinOps R$ 0,00) ===")
    files = get_tracked_or_all_files()
    check_secrets_and_hygiene(files)
    check_php_files(files)
    check_json_and_markdown(files)
    check_frontend_templates(files)
    run_php_unit_tests()

    pass_n = sum(1 for s, _, _ in results if s == "PASS")
    warn_n = sum(1 for s, _, _ in results if s == "WARN")
    fail_n = sum(1 for s, _, _ in results if s == "FAIL")
    print(f"=== Resumo QA: PASS={pass_n} | WARN={warn_n} | FAIL={fail_n} ===")
    return 1 if fail_n > 0 else 0


if __name__ == "__main__":
    sys.exit(main())
