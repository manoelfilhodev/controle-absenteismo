# Achados da validação geral

## Contagem

| Categoria | Encontrados | Em revisão na homologação |
| --- | ---: | ---: |
| Integridade de dados | 1 | 1 |
| Importação | 1 | 1 |
| Acessibilidade | 1 | 1 |
| Brechas de segurança confirmadas | 0 | 0 |
| **Total de falhas confirmadas** | **3** | **3** |

A contagem inclui falhas demonstradas no navegador, por análise da implementação com um cenário determinístico ou por medição objetiva de contraste. Limitações da cobertura, riscos residuais e suspeitas não reproduzidas ficam fora do total.

| ID | Gravidade | Evidência e impacto | Encaminhamento |
| --- | --- | --- | --- |
| ABS-01 | Alta | A chamada de destino consultava a equipe atual sem verificar chamadas fechadas em outra equipe ou turno no mesmo dia. Uma transferência após o fechamento podia repetir a pessoa nos indicadores. | Manter a primeira apuração para o dia. Acrescentada regressão com dois fechamentos e verificação da lista no dia seguinte. Suíte SQLite aprovada na HostGator no SHA `5054aea`. |
| ABS-02 | Média | A homologação recusou o cabeçalho legado “LÍDER RESPONSÁVEL” e aceitou o equivalente sem acento. O XLSX é o formato principal. | Corrigido o reconhecimento Unicode do cabeçalho legado e acrescentada regressão. Suíte SQLite aprovada na HostGator no SHA `5054aea`. |
| ABS-03 | Média | O contorno de campos do tema tinha contraste de 2,85:1 sobre o card. | Aumentado o contraste do token. Pendente validar foco e leitura em celular no ambiente. |

## Riscos e verificações em aberto

- A senha inicial baseada na chapa é um risco documentado. A matriz de acesso HTTP, a separação de sessão em MySQL e o reset em base descartável seguem no roteiro do Hades. Nenhuma brecha foi demonstrada nesta rodada.
- Confirmar a rotação da credencial de homologação que apareceu em erro durante a instalação. Essa ocorrência operacional fica fora da contagem de falhas de código.
- Onepage segmentado: conferir eventual sobreposição de divisória e título em PNG real. A geração e as dimensões foram confirmadas. Sem reprodução visual da sobreposição nesta rodada.
- O aceite ainda exige importação XLSX de próprios e terceiros, PDF salvo, testes mobile, workflow, MySQL, SMTP e restauração, além da validação dos casos corrigidos.

O SHA `5054aea` foi implantado na HostGator e a suíte SQLite passou com 24 verificações. As correções seguem na branch de homologação. Produção segue bloqueada até confirmação dos casos críticos por disciplina.

## Execução MySQL na HostGator

Em 21/12/2026, a execução do SHA `03de5f1` retornou 27 verificações aprovadas, conforme a saída do terminal compartilhada pelo operador. As três primeiras confirmaram o banco descartável e as 24 restantes passaram em MySQL. Foram confirmadas as migrations centrais e do cliente adicional, o isolamento de conta, chamada e calendário e a ausência de dupla contagem após transferência. O teste usou credencial exclusiva de QA. A aprovação cobre a suíte, sem substituir o roteiro manual de perfis, acessibilidade móvel, reset, SMTP e restauração.

## Ensaio de restauração

No MySQL descartável da HostGator, o operador gerou um dump, removeu um lançamento fictício, restaurou o dump e comparou a exportação resultante. Os dois dumps foram idênticos. O ensaio não alterou os bancos dos sites. Foram adicionados sete testes para a ação de reset, incluindo autenticação e escopos. No SHA `bbf151f`, a suíte SQLite em memória executada no PHP da HostGator passou com 31 verificações. Os sete casos de reset confirmaram bloqueio sem sessão Master, rejeição de senha incorreta, preservação de dados fora do escopo e manutenção da credencial Master. Os testes chamaram a ação do controlador com sessão e dados de teste. A navegação pelo menu permanece fora dessa evidência.
