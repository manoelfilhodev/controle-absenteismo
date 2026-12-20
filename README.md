# Controle de Absenteísmo

Aplicação PHP com MySQL para a chamada após o DDS. A liderança acessa pelo crachá e senha, registra apenas as ocorrências da equipe e fecha a chamada. A gestão acompanha a operação em um painel consolidado.

## Instalação na hospedagem compartilhada

O projeto usa Laravel 12, PHP 8.2 ou superior e MySQL. Ative as extensões exigidas pelo Composer, incluindo PDO MySQL, mbstring, OpenSSL, GD, XML e ZIP.

1. Crie um banco MySQL vazio e um usuário para a aplicação no cPanel. Configure um domínio ou subdomínio HTTPS cuja raiz web aponte para a pasta **public/** do projeto.
2. No terminal, na raiz do projeto, copie o arquivo de exemplo e instale as dependências.

   ```bash
   cp .env.example .env
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   ```

3. Edite o `.env` no servidor. Informe a URL HTTPS, os dados do MySQL e o remetente SMTP. Use `MAIL_SCHEME=smtp` para STARTTLS na porta 587 ou `MAIL_SCHEME=smtps` para TLS implícito na porta 465. Garanta que o PHP possa escrever em `storage/` e `bootstrap/cache/`.
4. Execute as migrations e crie seu acesso de gestão. O comando solicita a senha no terminal.

   ```bash
   php artisan migrate --force
   php artisan attendance:admin SEU_CRACHA 'Seu nome'
   php artisan optimize
   ```

5. Entre em **Configuração**, baixe o modelo em **Headcount** e importe a planilha completa. Use **Testar com meu crachá** para escolher uma equipe de homologação. O nome e o crachá do responsável vêm do Excel. No primeiro acesso, o usuário entra com a chapa como senha e define uma senha de pelo menos 12 caracteres.
6. Informe seu e-mail em **Avisos por e-mail**. Feche uma chamada em uma base de homologação e verifique o painel, o horário e a chegada do aviso. Depois configure os destinatários reais, desvincule sua equipe de teste e cadastre os demais líderes.

O procedimento pressupõe um banco vazio. Se uma instalação da versão PHP anterior já tiver dados, preserve uma cópia do banco e planeje a migração desse histórico antes de trocar a aplicação.

## Base de headcount

Preencha a aba **Headcount** com uma pessoa por linha. A primeira linha deve conter as colunas **CHAPA**, **TURNO**, **Admissão**, **Cargo**, **Setor**, **NOME**, **Crachá do responsável** e **Responsável**. Admissão aceita uma data do Excel ou texto no formato DD/MM/AAAA. Planilhas anteriores continuam aceitas e preservam Admissão e Cargo quando essas colunas estiverem ausentes. Formate os crachás como texto no Excel para preservar zeros à esquerda. O turno aceita o código usado pela operação.

Cada importação representa o quadro ativo completo. A chapa atualiza o cadastro do colaborador e o crachá do responsável atualiza o vínculo de equipe. Pessoas ausentes da nova lista saem das próximas chamadas. Os fechamentos anteriores permanecem disponíveis.

## Regras deste pacote

- Cada fechamento é único por equipe, data e turno. Datas disponíveis à liderança incluem o dia corrente e o anterior, para abranger a virada do turno C. A data da chamada é a de início do turno.
- A equipe do líder vem do cadastro. Folga, DSR e quem está fora da escala precisam ser informados na chamada. O sistema pressupõe presença para quem ficar sem ocorrência no fechamento.
- O painel conta dias com falta e dias com atestado. O ranking ordena por faltas. A operação visualiza dados das chamadas fechadas, com filtro de turno e período.
- O importador usa a planilha como cadastro da equipe. As datas históricas da planilha permanecem no arquivo original. Os indicadores do sistema começam nos fechamentos gravados no MySQL.
- O aviso usa um e-mail agregado por fechamento, sem nomes dos colaboradores. Os destinatários são registrados no momento do fechamento. O painel mostra o estado do envio e permite nova tentativa quando a mensagem ficou pendente ou falhou.
- Use um repositório privado para o código. Configuração, senhas e dados de colaboradores devem ficar no ambiente autorizado da operação.

## Perfis e fechamento

- **Líder:** lança e fecha a chamada da equipe vinculada ao crachá.
- **Supervisor, coordenador e gerente:** consultam o painel e corrigem chamadas fechadas.
- **RH:** consulta chamadas e cadastra usuários operacionais e de RH.
- **Administrador:** configura a operação, corrige chamadas e cadastra todos os perfis, inclusive outros administradores.

Para corrigir, abra o dia e o turno no **Painel**, localize a equipe em **Fechamentos do dia** e clique em **Ver ou corrigir**. O motivo é obrigatório e o histórico guarda a situação anterior, a nova situação, quem fez a alteração e quando.

Use **Gerar onepage** no painel para exportar o dia e o turno selecionados como imagem PNG. Em dispositivos que oferecem compartilhamento de arquivos, escolha o WhatsApp no menu do sistema. O botão **Baixar PNG** permite anexar a imagem manualmente. O resumo apresenta apenas totais.

## Clientes e acesso mestre

Depois de atualizar o código, rode `php artisan migrate --force`. A instalação existente fica no cliente **Bombril**. Seus colaboradores, chamadas, usuários e configurações permanecem nesse cliente.

Ative o primeiro acesso mestre com `php artisan attendance:master SEU_CRACHA`. O comando pede a senha atual do administrador. Entre novamente para abrir **Clientes**. Ali o mestre cria clientes, seleciona a base em uso e pode copiar o link de acesso. Cada cliente tem contas, equipes, headcount, avisos e chamadas próprios. Os crachás podem se repetir em clientes diferentes.

A opção **Zerar registros** exige o nome exato do cliente selecionado e a senha mestre. Escolha entre apagar só chamadas e correções, incluir férias e afastamentos ou apagar também o headcount. Todas as opções preservam as contas, senhas, perfis e preferências. A limpeza do headcount também desvincula os usuários das equipes. Faça um backup antes de limpar uma base.

## Absenteísmo e alertas

A taxa é **(faltas + atestados) ÷ previstos apurados** em chamadas fechadas. A base inclui presença, treinamento, falta e atestado. Folgas, DSR, férias, afastamentos e outras situações fora dessa base não entram no cálculo. O percentual geral é calculado sobre a soma das bases dos turnos. Dias sem base aparecem com um traço.

O painel mostra os **20 dias corridos** terminando na data selecionada. O alerta de faltas conta dias distintos com status **Falta**, considerando todos os turnos, e começa em **3 dias**. O administrador pode mudar o limite em **Configuração → Notificações**. O onepage reúne todos os turnos do dia e mostra os percentuais geral e por turno.

## Próprios e terceiros

Em **Configuração → Terceiros**, o administrador cadastra a prestadora e importa o **Modelo_Terceiros.xlsx** para ela. O sistema gera a chapa interna na primeira importação e preserva esse número ao reimportar o mesmo colaborador. A correspondência usa o nome na prestadora selecionada, com a data de admissão para distinguir homônimos. A importação de próprios substitui apenas o quadro de próprios; a de terceiros cadastra ou atualiza os nomes enviados para a prestadora.

A chamada reúne próprios e terceiros da equipe em uma única lista. No painel, **Onepage geral** consolida o total, e **Próprios e terceiros** mostra as duas apurações separadas, com taxa por turno em cada grupo. O vínculo é guardado no fechamento. Registros anteriores à inclusão de terceiros são tratados como próprios.

As prestadoras permanecem cadastradas após o reset da base operacional.

A tela **Equipes** mostra todo o efetivo ativo do cliente atual para administrador, gerente, coordenador e supervisor. Filtros por turno, equipe e colaborador ajudam a localizar próprios e terceiros. O mestre usa **Clientes** para mudar de base.

## Férias e afastamentos

RH e administradores registram os períodos em **Férias e afastamentos**. A data de início é inclusiva e a data de retorno é o primeiro dia fora do período. A chamada indica a situação automaticamente, e o líder não precisa lançá-la. Férias e afastamentos ficam fora da base do percentual. Chamadas já fechadas permanecem como registradas.

Para atualizar as bases adicionais após uma mudança de estrutura, execute `php artisan attendance:migrate-clients` depois de `php artisan migrate --force`.

## Primeiro acesso e redefinição de senha

Em **Configuração → Acessos**, cadastre nome, crachá e perfil. Escolha a equipe para líderes. A senha inicial é a chapa e só libera a tela de troca de senha. Os acessos existentes preservam sua senha. Após atualizar o sistema, entre novamente para iniciar uma sessão com verificação da credencial.

Administradores podem redefinir a senha temporária de usuários operacionais e de RH. O mestre também pode redefinir a de outros administradores. A redefinição encerra sessões anteriores e exige troca no próximo login.

## Diagnóstico de e-mail

Em **Configuração → Notificações**, use **Enviar teste** para verificar a configuração efetiva após executar `php artisan optimize`. O painel distingue configuração incompleta, erros de conexão, TLS, autenticação e recusas do servidor. Em **Fechamentos do dia**, use **Tentar envio** para avisos pendentes ou que falharam. Chamadas fechadas sem destinatários podem ser enviadas após cadastrar os endereços.

No cPanel, localize os dados de SMTP da caixa remetente em **Contas de e-mail → Conectar dispositivos**. Informe `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD` e `MAIL_FROM_ADDRESS` no .env da hospedagem. A caixa SMTP deve corresponder à conta de e-mail autorizada. O aplicativo exige TLS.

### Visão da chamada e cobertura de equipe

Mestre, coordenador e supervisor podem consultar a chamada de qualquer equipe do cliente atual. Para salvar, é preciso ter vínculo com a equipe e um perfil autorizado a lançar. Analistas têm as mesmas permissões de chamada dos líderes e podem cobrir a mesma equipe com crachá próprio. A data, a equipe e o turno continuam tendo um único fechamento.

O RH pode cadastrar prestadoras e importar próprios e terceiros em **Configuração**. As configurações de avisos continuam disponíveis aos administradores.

Para substituir só uma parte do quadro, use **Zerar próprios** ou **Zerar terceiros**. O grupo escolhido sai da base ativa, e o histórico, os acessos e as prestadoras são mantidos. Uma importação posterior pode reativar os cadastros.
