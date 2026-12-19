<div class="settings-layout">
<section class="panel">
<h2>Empresas terceiras</h2>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="provider">
<label>Nome da prestadora<input name="provider_name" maxlength="150" required></label>
<div class="actions"><button>Cadastrar prestadora</button></div>
</form>
</section>
<section class="panel">
<h2>Importar terceiros</h2>
<p>Informe os dados do colaborador e do responsável. O sistema gera a chapa no primeiro cadastro. Para nomes iguais, informe datas de admissão distintas.</p>
@if ($providers->isNotEmpty())
<form method="post" enctype="multipart/form-data" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="import-third">
<label>Prestadora<select name="provider_id" required>@foreach ($providers as $option)<option value="{{ $option->id }}" @selected($option->id===$provider?->id)>{{ rosterLabel($option->name) }}</option>@endforeach</select></label>
<label>Planilha em Excel<input name="roster" type="file" accept=".xlsx" required></label>
<div class="actions"><button><x-icon name="upload" />Importar terceiros</button><a class="button quiet" href="{{ route('headcount.template',['terceiros'=>1]) }}"><x-icon name="download" />Baixar modelo</a></div>
</form>
@else
<a class="button quiet" href="{{ route('headcount.template',['terceiros'=>1]) }}"><x-icon name="download" />Baixar modelo</a>
@endif
</section>
</div>
@if ($provider)
<section class="panel">
<div class="panel-head"><div><h2>Chapas dos terceiros</h2><p>{{ rosterLabel($provider->name) }}</p></div>
<form class="filters" method="get">
<input type="hidden" name="view" value="settings"><input type="hidden" name="section" value="third-party">
<label>Prestadora<select name="provider">@foreach ($providers as $option)<option value="{{ $option->id }}" @selected($option->id===$provider->id)>{{ rosterLabel($option->name) }}</option>@endforeach</select></label>
<button class="quiet">Abrir</button>
</form>
</div>
<div class="table"><table><thead><tr><th>Nome</th><th>Chapa gerada</th><th>Admissão</th><th>Turno</th><th>Setor</th></tr></thead><tbody>
@forelse ($providerPeople as $person)
<tr><td>{{ rosterLabel($person->name) }}</td><td><strong>{{ $person->person_badge }}</strong></td><td>{{ $person->admitted_on ? date('d/m/Y',strtotime($person->admitted_on)) : '—' }}</td><td>{{ $person->shift }}</td><td>{{ rosterLabel($person->area) }}</td></tr>
@empty<tr><td colspan="5">Nenhum colaborador importado para esta prestadora.</td></tr>@endforelse
</tbody></table></div>
@if ($providerPeople->hasPages())
<div class="actions">
@if ($providerPeople->previousPageUrl())<a class="button quiet" href="{{ $providerPeople->previousPageUrl() }}">Anterior</a>@endif
@if ($providerPeople->nextPageUrl())<a class="button quiet" href="{{ $providerPeople->nextPageUrl() }}">Próxima</a>@endif
</div>
@endif
</section>
@endif
