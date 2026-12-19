<div class="settings-layout">
<section class="panel">
<h2>Cliente em uso</h2>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="switch-client">
<label>Cliente<select name="target_client" required>
@foreach ($clients as $option)
<option value="{{ $option->id }}" @selected($option->id===$client->id)>{{ $option->name }}</option>
@endforeach
</select></label>
<div class="actions"><button>Selecionar cliente</button><a class="button quiet" href="{{ route('home',['cliente'=>$client->slug]) }}">Link de acesso</a></div>
</form>
</section>
<section class="panel">
<h2>Criar cliente</h2>
<p>O cliente começa com headcount, chamadas e acessos próprios.</p>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="create-client">
<label>Nome do cliente<input name="client_name" maxlength="100" required></label>
<div class="actions"><button>Criar cliente</button></div>
</form>
</section>
</div>
<section class="panel">
<h2>Zerar registros de {{ $client->name }}</h2>
<p>Apaga as chamadas, correções e colaboradores deste cliente. As contas são preservadas e os vínculos das equipes são limpos para receber a nova base.</p>
<form method="post" action="{{ route('actions') }}" autocomplete="off">
@csrf
<input type="hidden" name="action" value="reset-client">
<input type="hidden" name="reset_client_id" value="{{ $client->id }}">
<label>Digite {{ $client->name }} para confirmar<input name="confirm_client" required maxlength="100"></label>
<label>Senha mestre<input type="password" name="master_password" autocomplete="current-password" maxlength="72" required></label>
<div class="actions"><button class="danger-button">Zerar registros do cliente</button></div>
</form>
</section>
