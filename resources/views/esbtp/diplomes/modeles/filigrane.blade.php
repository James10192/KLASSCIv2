@if(filled($config['filigrane'] ?? null))
    <div style="position:fixed;left:0;width:100%;top:{{ $brouillon ? 29 : 43 }}%;text-align:center;word-wrap:break-word;font-weight:bold;
        line-height:1.1;color:{{ $config['couleur_filigrane'] ?? '#334155' }};font-size:{{ $config['taille_filigrane'] ?? 40 }}pt;
        transform:rotate({{ $config['angle_filigrane'] ?? -30 }}deg);opacity:{{ ($config['opacite_filigrane'] ?? 5)/100 }}">
        {{ $config['filigrane'] }}
    </div>
@endif
