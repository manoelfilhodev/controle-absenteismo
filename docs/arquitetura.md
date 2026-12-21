# Arquitetura, dados e contratos

## Componentes

PHP 8.2+, Laravel 12, MySQL, Blade, JavaScript e PhpSpreadsheet. A hospedagem serve apenas `public/`. O processo web acessa o banco e envia avisos agregados via SMTP. Sessões e cache usam arquivos na configuração de referência.

| Parte | Responsabilidade |
| --- | --- |
| `routes/web.php` e `bootstrap/app.php` | Rotas, sessão web e Gates de acesso |
| `SelectClient` e `ClientContext` | Cliente ativo, prefixo de tabelas e versão da credencial |
| `AttendanceController` | Entrada HTTP, casos de uso da operação e respostas |
| `app/Support/attendance.php` | Fechamento, cálculo, status e envio |
| `app/Support/headcount.php` | Leitura, validação e modelo Excel |
| `resources/views` e `public` | Fluxos Blade, chamada mobile, painel e exportação visual |

## Modelagem

```mermaid
erDiagram
    ACCOUNTS ||--o{ CLOSURES : fecha
    CLOSURES ||--o{ ATTENDANCE : registra
    PEOPLE ||--o{ ATTENDANCE : aparece
    PEOPLE ||--o{ PLANNED_LEAVES : possui
    PROVIDERS o|--o{ PEOPLE : vincula
    CLOSURES ||--o{ ATTENDANCE_CORRECTIONS : recebe
```

`client_registry` e `master_registry` são centrais. O cliente principal usa as tabelas sem prefixo, e clientes adicionais usam `c<ID>_` na mesma base física. A tabela `settings` de cada cliente inclui destinatários, chaves de responsável, limite de alerta e calendário. O índice único de `closures` cobre data, equipe e turno. A chave composta de `attendance` cobre chamada e pessoa. As migrations versionam o schema; clientes adicionais precisam do comando próprio após mudanças.

## Contratos web

| Fluxo | Entrada | Sucesso | Acesso e falha |
| --- | --- | --- | --- |
| `GET /` | `view`, filtros opcionais de data, turno, equipe ou status | HTML | Login ou visão conforme Gate; dados no cliente da sessão |
| `POST /` de fechamento | `action=save`, dia, turno, versão da lista e mapa de ocorrências | Redirecionamento com confirmação | Sessão e CSRF, equipe vinculada, estado atual da lista e bloqueio de fechamento duplicado |
| `POST /` de correção | `action=correct`, chamada, pessoa, status, motivo e última correção | Redirecionamento e evento histórico | Gate de correção; entrada inválida ou registro já alterado impede gravação |
| `GET /headcount/modelo` | Flag opcional de terceiros | XLSX | Gestão de headcount |
| `GET /relatorios/chamada/{format}` | `excel` ou `pdf`, início, fim e status | XLSX ou HTML para impressão | Gate de leitura de relatórios, período validado e cliente da sessão |

## Decisões e exceções ao padrão

- **ADR-001** Preservar Blade e o monólito na homologação. O controller ainda agrega responsabilidades. Separar por caso de uso após cobertura e em PRs menores reduz a chance de regressão.
- **ADR-002** Manter o isolamento lógico existente. Homologação e produção precisam de bancos físicos distintos. O prefixo por cliente é uma separação dentro de cada ambiente, com risco de consulta sem escopo.
- **ADR-003** Documentar rotas web existentes. O padrão de API versionada se aplica se houver uma API pública futura.
- **ADR-004** Aplicar Systex Default na homologação. Os tokens visuais ficam em `public/style.css` e são usados também no onepage. A aprovação exige conferir contraste e uso da chamada no celular.
