# Runbook de operação

## Ambientes

| Ambiente | Ref | Dados | Estado |
| --- | --- | --- | --- |
| Produção | `main` | Banco e configuração atuais | Em operação, fora da implantação desta branch |
| Homologação | `homolog/systex` | Banco MySQL separado, credenciais e APP_KEY próprias, dados fictícios | Branch de preparação. Provisionar ambiente web antes dos testes manuais |

Para homologação, criar subdomínio HTTPS próprio apontando para `public/` de um checkout separado. Configurar `.env`, APP_KEY exclusiva, banco e usuário exclusivos e destinatários de teste. Validar bandeira de ambiente, URL, PHP CLI e permissões de escrita. Usar backup de homologação com dados fictícios para o ensaio de restauração.

## Deploy e aceite

- Identificar SHA, ambiente e responsável. Conferir a aba Actions e o roteiro de QA.
- Conferir dependências com Composer e revisar migrations da versão. Em hospedagem compartilhada, usar o mesmo PHP para Composer e Artisan.
- Fazer backup antes de mudanças de banco e registrar versão anterior. Aplicar `php artisan migrate --force` e `php artisan attendance:migrate-clients` quando houver mudança de schema. Recompilar cache com `php artisan optimize:clear` e `php artisan optimize`.
- Verificar página inicial, login, chamada, relatório, 500s nos logs e SMTP de teste. Registrar resultado e revisar evidências antes de promover mudanças à produção.

## Backup, rollback e incidente

Cobrir banco MySQL completo, configuração e arquivos operacionais existentes em armazenamento protegido. Validar restauração em banco separado antes de considerar o backup utilizável. Frequência, retenção, responsável e objetivos de recuperação ficam a cargo da operação.

Ao detectar 500 recorrente, acesso indevido ou falha de fechamento, suspender a promoção, registrar SHA, horário e sintoma sem dados pessoais e verificar `storage/logs` com acesso restrito. Se compatível com o schema, publicar a versão anterior por artefato ou commit revisado e reconstruir cache. Se houver incompatibilidade, aprovar o plano de recuperação antes da restauração, pois lançamentos posteriores ao backup podem ser perdidos. Em seguida, testar login, chamada e relatório e registrar o resultado. 
