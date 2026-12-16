{{-- Pied commun aux fiches d'évaluation et aux actes : École, arrêté d'habilitation et site web (réglages de l'application) --}}
@php($site = \App\Support\ReglagesApplication::texte('ecole.site'))
{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}, {{ \App\Support\ReglagesApplication::texte('ecole.universite') }}<br>
{{ \App\Support\ReglagesApplication::texte('ecole.arrete') }}<br>
@if ($site !== '')<a href="{{ $site }}" style="color: #14563f">{{ preg_replace('#^https?://|/$#', '', $site) }}</a>@endif
