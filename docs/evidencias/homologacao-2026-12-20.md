# Parecer de homologação Systex

Data: 20/12/2026. Revisão de código e tema: `372af3467cd66b40b5549321e897ca4fb904b09a`. Ambiente: homologação, com colaboradores e lançamentos fictícios. O SHA da branch foi confirmado no GitHub. O painel autenticado confirmou a implantação funcional, sem leitura independente do SHA na HostGator.

## Evidências

| Caso | Resultado |
| --- | --- |
| Suíte pelo terminal | 20 verificações SQLite em memória passaram, conforme saída compartilhada pelo operador. Inclui vida da sessão por Gate, cálculo, XLSX e HTML para impressão, sem substituir o roteiro HTTP. |
| Login web | Painel abriu com perfil Administrador no subdomínio de homologação. |
| Importação e vínculo | Cinco próprios fictícios ativos distribuídos em Alfa e Beta. Alfa ficou com quatro no turno A. Importação pelo formato Markdown legado sem acentos no cabeçalho; a variante com “LÍDER RESPONSÁVEL” foi recusada. XLSX de headcount e terceiros seguem pendentes. |
| Chamada | Alfa fechada em 20/12, turno A, com uma falta e três presenças automáticas. Painel mostrou quatro previstos e 25,0%. |
| Correção | A falta fictícia foi convertida em atestado pelo perfil Administrador. Histórico mostrou status anterior e novo, autor, horário e motivo. Matriz RH/Supervisão no navegador segue pendente. |
| Relatório | Quatro registros e status esperado no HTML. Excel iniciou e concluiu download pelo navegador; o conteúdo foi verificado na suíte SQLite, e o arquivo gerado no MySQL ainda precisa de conferência de conteúdo. |
| PDF e onepage | Página de impressão exibiu os quatro registros. Salvamento em PDF ainda não verificado. Onepage segmentado gerou prévia PNG de 1080 × 1066 no navegador. O modo geral passou na simulação de Canvas com o segmentado. |
| Calendário | Operação especial fictícia foi gravada e mostrou a observação na chamada do dia. |
| Reversão do vínculo | A equipe de teste foi desvinculada da conta Administrador. Os registros fictícios, a chamada e a data de calendário foram mantidos na homologação como evidência. |

## Pareceres por disciplina

Os nomes identificam os papéis do framework usados na revisão. Aceite humano e validações de infraestrutura continuam sujeitos às evidências descritas abaixo.

| Agente | Parecer |
| --- | --- |
| Atlas | **Homologação em andamento.** Bloquear promoção até concluir critérios críticos, restauração e aceite do responsável. |
| Athena | **Parcial.** Chamada e correção de referência passaram. Transferência após fechamento precisa de regra explícita e teste, pois a pessoa pode ser apurada em outra equipe no mesmo dia. |
| Prometeu | **Parcial.** Arquitetura e contratos coerentes com a implementação. Confirmar troca de cliente pela sessão em MySQL. |
| Gaia | **Parcial.** Fechamento e correção gravados no MySQL. Faltam isolamento entre clientes em MySQL, transações concorrentes e ensaio de restauração. |
| Vulcan | **Pendente de evidência.** Estrutura e workflow revisados. Nenhuma execução do Actions localizada para o SHA validado. |
| Ares | **Parcial.** Login, importação legada, fechamento, correção, exportação e calendário observados. Faltam XLSX de importação, terceiros, transferências e reset controlado. |
| Apollo | **Parcial.** Systex Default aplicado. Texto e botões passaram na verificação das combinações principais. A borda padrão de campo tem contraste de 2,85:1 sobre o card. Ajustar e conferir foco, celular e layout dos dois PNGs. |
| Hermes | **Não aplicável a app nativo.** O uso no navegador móvel permanece no aceite Apollo. |
| Orion | **Parcial.** Suíte SQLite e roteiro web de referência passaram nos casos registrados. Completar matriz e regressão em MySQL. |
| Hades | **Parcial.** Gates, limitação de tentativas, versão de credencial e controle de exportação revisados. Falta testar perfis, troca de cliente e reset em uma base descartável, além de confirmar rotação da credencial que apareceu em erro anterior. |
| Cronos | **Fora do piloto interno.** Custos e limites de hospedagem devem ser medidos antes da expansão. |
| Mercurius | **Fora do piloto interno.** Sem fluxo comercial ou CRM nesta entrega. |
| Aurora | **Parcial no escopo visual.** Identidade Systex confirmada no código; revisão mobile e das peças exportadas segue com Apollo. |
| Themis | **Pendente de aceite humano.** Definir responsabilidade, acessos e retenção para dados reais, exportações e backups. |
| Titan | **Parcial.** Acesso à homologação confirmado. Faltam SHA hospedado, SMTP com destinatário de teste, conferência dos logs e restauração em base separada. |

## Bloqueios antes da promoção

1. Reproduzir em homologação a transferência após fechamento e tomar uma decisão sobre qual chamada contabiliza o colaborador no dia. Cobrir a regra com regressão.
2. Ajustar o contraste do contorno dos campos e validar os fluxos reais de celular, teclado, exportação e impressão.
3. Concluir matriz de permissões, testes com segundo cliente no MySQL, reset em base descartável, ensaio de restauração e validação do SMTP.
4. Registrar resultado do workflow, evidências pendentes e aceite do responsável.
