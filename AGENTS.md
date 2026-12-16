# AGENTS.md — wp-agent-hub (Piloto Remoto Antigravity)

## Escopo do Projeto
- Repositório técnico da fábrica web WordPress / frontend (`aistudio-frontend`, `mu-plugins`, `plugins`).
- Modo obrigatório de operação remota: **Pedir Revisão (`Request Review`)**. Nunca executar em modo Turbo/Auto sem revisão humana.

## Regras Invioláveis
1. **Zero Segredos e Zero Dados Pessoais:** Nunca ler, copiar, logar ou commitar `.env`, chaves de API, senhas, tokens ou dados pessoais/`FAMILIA`.
2. **FinOps R$ 0,00:** Não instalar serviços pagos, APIs externas tarifadas ou dependências pesadas sem aprovação prévia.
3. **Zero Deleção:** Não remover arquivos existentes sem justificativa explícita no PR; preferir ajustes incrementais e reversíveis.
4. **Escopo do Piloto Atual (`feat/piloto-remoto-qa-templates`):**
   - Auditar HTML/CSS/JS, links quebrados, SEO básico e acessibilidade.
   - Adicionar script leve de checagem automática sem custo (`FinOps R$ 0,00`).
   - Abrir Pull Request com saída real dos testes executados.

## Validação Mínima Antes do PR
- Conferir `git status` e `git diff` limpos (zero arquivos temporários ou `.env`).
- Executar o script de checagem criado e anexar o log real de saída na descrição do PR.
