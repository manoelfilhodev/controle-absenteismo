# QA e evidências de release

## Validação por disciplina

Para mudanças nesta branch, registre as disciplinas Systex aplicáveis, evidências verificadas e pendências. Para uma disciplina fora do escopo, registre o motivo. A promoção depende da conclusão dos cenários críticos e do aceite do responsável.

- [Parecer de homologação de 20/12/2026](evidencias/homologacao-2026-12-20.md)
- [Relatório de achados e correções](evidencias/achados-homologacao.md)

## Automação

`APP_ENV=testing php tests/validate.php` executa a suíte em SQLite de memória após `composer install`. Para MySQL, use `APP_ENV=testing php tests/validate.php --mysql` com o banco vazio e descartável `controle_absenteismo_test` (o prefixo de conta do cPanel é aceito). Informe esse banco em `DB_DATABASE` apenas no processo da suíte e use `APP_CONFIG_CACHE` apontando para um caminho temporário novo. A suíte prepara fixtures e deixa tabelas de teste no MySQL. Recrie somente o banco descartável para outra execução. O workflow valida sintaxe PHP e JavaScript, compila Blade e roda as integrações em SQLite e MySQL.

| Risco | Severidade | Cobertura |
| --- | --- | --- |
| Relatório de outro cliente ou perfil indevido | Crítica | Checagem do Gate e isolamento com duas bases na suíte; troca completa de sessão em homologação |
| Chamada duplicada, cobertura errada ou férias sobrescritas | Alta | Suíte com fechamento real, ocorrência de outra equipe, versão obsoleta, férias e presença automática |
| Indicador divergente | Alta | Caso de cálculo com presença, falta e férias |
| XLSX incorreto ou fórmula interpretada | Alta | Leitura do XLSX exportado e conferência da célula de texto; verificação do HTML de impressão |
| Reset ou importação indevida | Crítica | Roteiro manual com banco descartável |
| Operação mobile, SMTP e PDF no navegador | Alta | Roteiro manual em hospedagem e navegador de homologação |

## Roteiro manual

1. Entrar de celular com um líder e com RH vinculado. No primeiro acesso usar a credencial fictícia e definir a senha.
2. Fechar uma chamada com falta, atestado e presença automática. Conferir data, turno, painel, onepage e aviso com destinatário de teste.
3. Com RH e Supervisão, corrigir uma falta, checar motivo e trilha. Com líder, conferir ausência de acesso a correções gerenciais.
4. Transferir responsável e um próprio e um terceiro. Conferir chamadas, escopo da nova equipe e histórico.
   No mesmo roteiro visual, conferir o tema Systex Default no painel e no celular, foco de teclado, contraste de ações, seletor de ocorrência e cores do onepage exportado.
5. Importar uma planilha completa de próprios e uma de terceiros. Conferir totais, estabilidade das chapas, turno ADM e ausência de efeitos sobre o outro cliente.
6. Filtrar relatório por dia e período. Baixar Excel, salvar PDF pela impressão e conferir totais e paginação.
7. Cadastrar feriado e operação especial no calendário e confirmar a mensagem na chamada do dia.
8. Em base descartável, executar cada camada de reset e confirmar acessos preservados e isolamento das categorias aplicáveis.
9. Restaurar o backup de teste e repetir os casos prioritários.

## Go/no-go

Go exige workflow verde, cenários críticos de homologação aprovados, versão registrada, restauração validada e liberação do responsável. No-go para falha de isolamento, fechamento, cálculos, exportação ou acesso obrigatório. Registre SHA, ambiente, cenário, resultado, evidência sem dados reais, responsável e data. Aprovação e evidência de produção são eventos distintos.
