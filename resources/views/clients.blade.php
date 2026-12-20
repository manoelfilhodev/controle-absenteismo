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
<section id="zerar-registros" class="panel" aria-labelledby="reset-heading" tabindex="-1">
<h2 id="reset-heading">Zerar registros de {{ $client->name }}</h2>
<p>Escolha o que limpar neste cliente. Todas as opções preservam os usuários, as senhas e os perfis de acesso.</p>
<form method="post" action="{{ route('actions') }}" autocomplete="off">
@csrf
<input type="hidden" name="action" value="reset-client">
<input type="hidden" name="reset_client_id" value="{{ $client->id }}">
<fieldset class="reset-scopes">
<legend>O que você quer zerar?</legend>
<label><input type="radio" name="reset_scope" value="calls" @checked(old('reset_scope','calls')==='calls') required>
<span><strong>Só lançamentos</strong><small>Apaga chamadas e correções. Mantém o headcount, os vínculos de equipe e os períodos do RH.</small></span></label>
<label><input type="radio" name="reset_scope" value="periods" @checked(old('reset_scope')==='periods')>
<span><strong>Lançamentos e períodos do RH</strong><small>Apaga também férias e afastamentos. Mantém o headcount e os vínculos de equipe.</small></span></label>
<label><input type="radio" name="reset_scope" value="own" @checked(old('reset_scope')==='own')>
<span><strong>Zerar próprios</strong><small>Retira os próprios do quadro ativo. Mantém os terceiros e o histórico de chamadas.</small></span></label>
<label><input type="radio" name="reset_scope" value="third" @checked(old('reset_scope')==='third')>
<span><strong>Zerar terceiros</strong><small>Retira os terceiros do quadro ativo. Mantém os próprios, as prestadoras e o histórico de chamadas.</small></span></label>
<label><input type="radio" name="reset_scope" value="headcount" @checked(old('reset_scope')==='headcount')>
<span><strong>Base operacional completa</strong><small>Apaga também o headcount e desvincula as equipes dos usuários. Mantém as prestadoras cadastradas.</small></span></label>
</fieldset>
<label>Digite {{ $client->name }} para confirmar<input name="confirm_client" required maxlength="100"></label>
<label>Senha mestre<input type="password" name="master_password" autocomplete="current-password" maxlength="72" required></label>
<div class="actions"><button class="danger-button">Confirmar reset</button></div>
</form>
</section>
