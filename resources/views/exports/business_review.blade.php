<!doctype html>
<html><head><meta charset="utf-8"><style>body{font:10px DejaVu Sans,sans-serif;color:#173552}table{border-collapse:collapse;width:100%}td,th{border:1px solid #cad4db;padding:4px}th{background:#e7eff5}h2{page-break-after:avoid}</style></head>
<body><h1>Business Review</h1><p>{{ $title }}</p>
@foreach($tables as $name=>$rows)
<h2>{{ $name }}</h2>
@if(count($rows))
<table><thead><tr>@foreach(array_keys($rows[0]) as $key)<th>{{ str_replace('_',' ',$key) }}</th>@endforeach</tr></thead><tbody>
@foreach($rows as $row)<tr>@foreach(array_keys($rows[0]) as $key)<td>{{ $row[$key] ?? 'Pending source verification' }}</td>@endforeach</tr>@endforeach
</tbody></table>
@else<p>No rows for the selected scope.</p>@endif
@endforeach</body></html>
