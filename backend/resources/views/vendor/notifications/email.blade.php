<x-mail::message>
{{-- Titre, puis salutation --}}
@isset($titre)
<h1 class="titre">{{ $titre }}</h1>
@endisset

{{ $greeting ?: 'Bonjour,' }}

{{-- Texte --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Bouton --}}
@isset($actionText)
<x-mail::button :url="$actionUrl" :color="$level === 'error' ? 'error' : 'primary'">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Suite --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Signature --}}
@if (! empty($salutation))
{{ $salutation }}
@else
Cordialement,<br>
**La scolarité**<br>
{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}
@endif

{{-- Lien de secours --}}
@isset($actionText)
<x-slot:subcopy>
Si le bouton « {{ $actionText }} » ne fonctionne pas, copiez cette adresse dans votre navigateur :
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
