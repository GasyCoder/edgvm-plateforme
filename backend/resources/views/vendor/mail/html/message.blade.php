@php($application = \App\Support\ReglagesApplication::public())
@php($texte = fn (string $cle): string => \App\Support\ReglagesApplication::texte($cle))
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="rtrim((string) config('app.frontend_url', config('app.url')), '/')">
{{ $application['nom'] }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Pied de page : coordonnées de l'École (Paramètres > Application) --}}
<x-slot:footer>
<x-mail::footer>
**{{ $application['ecole'] }}**<br>
{{ $application['universite'] }}@if ($texte('ecole.adresse')), {{ $texte('ecole.adresse') }}@endif<br>
{{ $texte('ecole.arrete') }}

@if ($texte('ecole.contact_email'))E-mail : [{{ $texte('ecole.contact_email') }}](mailto:{{ $texte('ecole.contact_email') }})<br>
@endif
@if ($texte('ecole.contact_telephone'))Téléphone : {{ $texte('ecole.contact_telephone') }}<br>
@endif
@if ($texte('ecole.site'))Site : [{{ preg_replace('#^https?://#', '', $texte('ecole.site')) }}]({{ $texte('ecole.site') }})
@endif

Message envoyé par la plateforme {{ $application['nom'] }}. Vous pouvez y répondre : votre réponse arrive à l'École. S'il ne vous est pas destiné, merci de nous le signaler et de le supprimer.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
