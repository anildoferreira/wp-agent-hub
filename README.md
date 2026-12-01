# WP Agent Hub v1.0.0

Backend Headless WordPress (Padrão C — Headless Híbrido 2027) para Agentes e Skills consumidos via REST/MCP pelo Google AI Studio e portais desacoplados.

## Componentes
- `plugins/agent-hub-core/agent-hub-core.php` (`v1.0.0`): CORS configurável (`agent_hub_cors_origins`), `/wp-json/agentes/v1/health`, `/manifest`, `/execute`, `/mcp` (JSON-RPC 2.0 Streamable HTTP) e `/optin` (consentimento explícito LGPD + integração nativa Mailster).
- `mu-plugins/agent-skill-collections.php`: Governança de coleções de skills (`/skills`, `/skills/toggle`).
- `plugins/agent-asaas-financeiro/`: Tools Asaas v3 (cobranças, clientes, PIX).
- `plugins/agent-memoria-tarefas/`: CPTs `agent_memory` e `agent_task` para memória e fila P0/P1/P2.

## Segurança
- Credenciais sensíveis permanecem exclusivamente no `.env` (ignorado pelo Git) ou em `wp_options` no painel WP Admin.
- Endpoint `/optin` exige `email` válido, `consent: true` e proteção anti-spam honeypot (`website`).
