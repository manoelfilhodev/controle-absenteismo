# Segurança e privacidade

| Controle existente | Evidência no código | Validação |
| --- | --- | --- |
| Credencial e primeiro acesso | Hash da senha, troca inicial e verificação de versão da credencial na sessão | Gates automatizados; login completo em homologação |
| Acesso por perfil e equipe | Gates, checagem do vínculo e nova leitura da conta antes do fechamento | Suite de integração e roteiro por perfil |
| Isolamento por cliente | Contexto por sessão e tabelas operacionais prefixadas | Migrations e registros fictícios em dois clientes na suíte |
| Registro de correção | Status anterior, novo, autor, motivo e horário | Conferir trilha ao corrigir em homologação |
| Exportação | Gate do relatório e células de texto em XLSX | Teste do conteúdo, filtro e tipo de célula |
| Reset | Verificação de Master, nome do cliente e senha | Validar todos os escopos em uma base descartável |

Use dados fictícios em homologação e em capturas de QA. Mantenha arquivos de backup, planilhas, exportações nominais, credenciais e logs detalhados em armazenamento restrito. O repositório público contém somente código e dados de teste fictícios.

## Riscos e decisões pendentes

- A senha inicial associada ao crachá tem baixa entropia. Validar o processo de entrega e troca de credenciais antes de ampliar o acesso e avaliar política de credenciais em alteração própria.
- O isolamento é lógico dentro do MySQL. Revisar consultas novas para contexto de cliente e validar regressões de troca de sessão.
- Definir responsáveis e retenção de backups, logs, cadastros e exportações com a operação e o RH. Registrar o acordo antes da adoção em novos clientes.
- A auditoria de correções existe. Avaliar trilha específica de transferências, calendário e resets em evolução separada.
