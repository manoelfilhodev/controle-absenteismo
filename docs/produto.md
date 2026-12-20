# Produto e regras de negócio

## Objetivo e escopo

Registrar as ocorrências do turno após o DDS, consolidar absenteísmo e dar ao RH acesso aos registros de cada cliente. O fluxo no celular deve permitir fechar a chamada marcando somente exceções.

| Regra | Critério de aceite |
| --- | --- |
| Chamada | Um fechamento por cliente, equipe, turno e data operacional. Pessoas sem ocorrência ficam presentes. Um formulário antigo com quadro alterado deve ser recusado. |
| Datas | A chamada aceita o dia atual e o anterior. A data operacional corresponde ao início do turno. O calendário informa o planejamento de um dia sem alterar a chamada automaticamente. |
| Acesso | Usuário ativo com equipe vinculada pode fechar a própria chamada, inclusive RH, Administração ou Supervisão. O primeiro acesso exige trocar a senha inicial. Master, Coordenação e Supervisão podem consultar a chamada de outras equipes. |
| Correção | RH, Supervisão, Coordenação, Gerência e Administração podem corrigir chamadas fechadas. O sistema guarda status anterior, novo status, autor, data e motivo. |
| Vínculo | Master, Coordenação e Supervisão podem trocar o responsável ou mover um colaborador. Um vínculo individual funciona tanto para próprios quanto para terceiros. |
| Importação | Próprios usam substituição do quadro ativo da categoria. Terceiros são cadastrados ou atualizados por prestadora e recebem chapa interna. Importações podem substituir dados individuais mantidos no cadastro. |
| Períodos do RH | Férias e afastamentos usam início inclusivo e retorno exclusivo. Chamadas fechadas ficam no histórico. |
| Métricas | Numerador de faltas e atestados. Denominador de presenças, treinamentos, faltas e atestados em chamadas fechadas. Sem base apurada, exibe traço. Painel tem histórico de 20 dias e alerta por dias distintos com falta. |
| Relatórios | Resumo e lançamentos fechados por período, com filtro de status, XLSX e versão para salvar PDF pelo navegador. Onepage PNG geral e por vínculo. |
| Reset | Master confirma com senha e nome do cliente. Escopos incluem chamadas, períodos, quadro operacional e desativação separada de próprios ou terceiros. Contas e senhas são preservadas. |

## Riscos de operação

Uma planilha parcial de próprios pode desativar pessoas que ficaram fora dela. Validar a contagem por turno antes de importar e manter a planilha anterior em local autorizado. Se a pessoa já foi apurada no dia, uma transferência de equipe ou mudança de turno preserva aquele fechamento e a pessoa fica fora da chamada de destino nesse mesmo dia. No dia seguinte, entra normalmente pela equipe e turno do cadastro. Transferências antes do primeiro fechamento valem no mesmo dia.
