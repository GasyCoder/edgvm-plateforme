@php($texte = fn (string $cle): string => \App\Support\ReglagesApplication::texte($cle))
<x-mail::layout>
<x-slot:header>
{{ $texte('ecole.nom') }}
{{ $texte('ecole.universite') }}
</x-slot:header>

{{ $slot }}

@isset($subcopy)
<x-slot:subcopy>
{{ $subcopy }}
</x-slot:subcopy>
@endisset

<x-slot:footer>
----------
{{ $texte('ecole.nom') }}
{{ $texte('ecole.universite') }}, {{ $texte('ecole.adresse') }}
{{ $texte('ecole.arrete') }}
E-mail : {{ $texte('ecole.contact_email') }}
Téléphone : {{ $texte('ecole.contact_telephone') }}
Site : {{ $texte('ecole.site') }}
</x-slot:footer>
</x-mail::layout>
