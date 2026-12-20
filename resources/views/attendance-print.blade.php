<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Relatório de chamada {{ $from }} a {{ $to }}</title>
<style>
body { font: 14px/1.4 system-ui, sans-serif; margin: 1.2rem; color: #17212e; }
h1, h2, p { margin: 0 0 .6rem; }
section { margin: 1.2rem 0; }
table { width: 100%; border-collapse: collapse; }
td, th { border: 1px solid #aab2bc; padding: .3rem; text-align: left; overflow-wrap: anywhere; }
tr { break-inside: avoid; }
thead { display: table-header-group; }
.overview-stats { display: grid; grid-template-columns: repeat(auto-fit,minmax(150px,1fr)); gap: .35rem .8rem; }
.overview-stats div { display: flex; justify-content: space-between; border-bottom: 1px solid #aab2bc; gap: .4rem; }
dd { margin: 0; }
@media screen { .table { overflow: auto; } }
@media print { .print-controls { display: none; } body { margin: 0; font-size: 10pt; } }
</style>
</head>
<body>
<h1>Relatório de chamada</h1>
<p>{{ $clientName }} · {{ date('d/m/Y',strtotime($from)) }} a {{ date('d/m/Y',strtotime($to)) }}</p>
<p>Detalhes · {{ STATUSES[$status] ?? 'Todos os status' }}</p>
<div class="print-controls"><button type="button" onclick="window.print()">Imprimir / salvar PDF</button></div>
@include('attendance-report',['printing'=>true,'canCorrect'=>false])
</body>
</html>
