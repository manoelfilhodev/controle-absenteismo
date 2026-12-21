<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#0b0b0b">
<title>Definir senha | Controle de Absenteísmo</title>
<link rel="stylesheet" href="{{ asset('style.css').'?v=systex-default-2' }}">
</head>
<body class="sign-in">
<div class="app-shell"><main class="workspace">
<form class="panel login" method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="finish-first-access">
<h1>Definir nova senha</h1>
<p>{{ rosterLabel($account->name) }}, escolha uma senha de pelo menos 12 caracteres para acessar o sistema.</p>
@if (session('message'))<p class="message" role="status">{{ session('message') }}</p>@endif
@if ($errors->any())<p class="message" role="alert">Use de 12 a 72 caracteres e confirme a mesma senha nos dois campos.</p>@endif
<label>Nova senha<input name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
<label>Confirmar senha<input name="password_confirmation" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
<button>Salvar senha e entrar</button>
</form>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="logout">
<button class="quiet">Sair</button>
</form>
</main></div>
</body>
</html>
