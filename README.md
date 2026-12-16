# WP Agent Hub v1.0.0

Backend Headless WordPress (Padrão C — Headless Híbrido 2027) para Agentes e Skills consumidos via REST/MCP pelo Google AI Studio e portais desacoplados.

## Componentes
- `plugins/agent-hub-core/agent-hub-core.php` (`v1.0.0`): CORS configurável (`agent_hub_cors_origins`), `/wp-json/agentes/v1/health`, `/manifest`, `/execute`, `/mcp` (JSON-RPC 2.0 Streamable HTTP) e `/optin` (consentimento explícito LGPD + integração nativa Mailster).
- `mu-plugins/agent-skill-collections.php`: Governança de coleções de skills (`/skills`, `/skills/toggle`).
- `plugins/agent-asaas-financeiro/`: Tools Asaas v3 (cobranças, clientes, PIX).
- `plugins/agent-memoria-tarefas/`: CPTs `agent_memory` e `agent_task` para memória e fila P0/P1/P2.

## Segurança
- Credenciais sensíveis permanecem exclusivamente no `.env` (ignorado pelo Git) ou em `wp_options` no painel WP Admin (a chave Asaas nunca é ecoada no HTML do formulário).
- Endpoint `/optin` exige `email` válido, `consent: true`, proteção anti-spam honeypot (`website`) e rate limiting via WordPress Transients.
- Endpoints `/manifest`, `/execute`, `/mcp` e `/skills` exigem `edit_posts`; tools financeiras (`financeiro-asaas`) e `/skills/toggle` exigem `manage_options`.
- Endpoint `/health` oculta `wp_version` e `php_version` para chamadas não autenticadas.

## QA Automatizado (`FinOps R$ 0,00`)
Execute a suíte leve de auditoria e testes unitários PHP CLI (sem banco de dados e sem dependências pagas):

```bash
bash scripts/qa-check.sh
```

A checagem valida:
1. **Zero Segredos & Higiene Git:** ausência de `.env*`, chaves, logs e padrões de tokens/dados pessoais.
2. **PHP (`php -l` + qualidade WP + HTML inline do WP Admin):** sintaxe, `ABSPATH`, `permission_callback`, `wp_insert_post(..., true)` e acessibilidade do painel.
3. **JSON, Markdown e Portabilidade:** sintaxe JSON, links relativos em `.md` e avisos informativos (`WARN`) de portabilidade.
4. **Templates HTML/CSS/JS, SEO básico e Acessibilidade:** auditor pronto e ativo para `aistudio-frontend/` e futuros templates.
5. **Testes Unitários PHP CLI (`scripts/test-wp-stubs.php`):** cobre `/health`, `/optin`, `/skills/toggle`, `/manifest`, `/execute`, `/mcp`, CORS e validações das tools Asaas e Memória/Tarefas.
