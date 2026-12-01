@php use App\Support\Money; @endphp

<x-mise-en-page :titre="__('Livraison et validation')">
    <div class="conteneur" data-page-commande data-devis="{{ route('cart.quote', [], false) }}" @unless ($staffSession) data-envoi="{{ route('checkout.store', [], false) }}" @endunless>
        <h1 class="pt-6 text-2xl font-bold">{{ __('Livraison et validation') }}</h1>
        @if ($staffSession)
            <p class="mt-2 rounded-xl bg-creme p-3 text-sm font-semibold">{{ __('Vous êtes connecté avec un compte de l’équipe. Pour commander, déconnectez-vous.') }}</p>
        @elseif (! $customer)
            <p class="mt-2 rounded-xl bg-creme p-3 text-sm"><strong>{{ __('Aucun compte n’est nécessaire.') }}</strong> {{ __('Pour retrouver vos commandes plus tard, vous pouvez') }} <a href="{{ route('checkout.signin') }}" class="font-bold text-vert underline">{{ __('vous connecter avec Google') }}</a> {{ __('(facultatif).') }}</p>
        @endif
        <p class="mt-2 text-sm"><a href="{{ route('guide') }}" class="text-vert underline">{{ __('Besoin d’aide ? Voir comment acheter (vidéo et PDF)') }}</a></p>
        <noscript><p class="mt-4 rounded-xl bg-creme p-4">{{ __('Cette page a besoin de JavaScript.') }}</p></noscript>

        <div data-vide class="mt-6 rounded-xl border border-dashed border-neutral-300 p-10 text-center" hidden>
            <p class="font-semibold">{{ __('Votre panier est vide.') }}</p>
            <a href="{{ route('search') }}" class="bouton-principal mt-4">{{ __('Voir les produits') }}</a>
        </div>

        <div data-contenu class="mt-6 flex flex-col gap-8 lg:flex-row-reverse lg:items-start" hidden>
            {{-- Récapitulatif : en haut et repliable sur téléphone, à droite sur ordinateur --}}
            <aside class="lg:sticky lg:top-36 lg:w-2/5">
                <details data-recapitulatif class="rounded-2xl border border-neutral-200 bg-neutral-50 p-4">
                    <summary class="flex cursor-pointer justify-between gap-3 font-bold"><span>{{ __('Résumé de la commande ▾') }}</span><span data-total-resume></span></summary>
                    <ul data-lignes class="mt-2 divide-y divide-neutral-200"></ul>
                    <a href="{{ route('cart') }}" class="text-sm text-vert underline">{{ __('Modifier le panier') }}</a>
                    <dl class="mt-4 space-y-2 border-t border-neutral-200 pt-4 text-sm">
                        <div class="flex justify-between gap-3"><dt>{{ __('Sous-total') }} · <span data-nombre>0</span> {{ __('article(s)') }}</dt><dd data-sous-total></dd></div>
                        <div data-ligne-reduction class="flex justify-between gap-3 text-vert" hidden><dt>{{ __('Réduction') }}</dt><dd data-reduction></dd></div>
                        <div class="flex justify-between gap-3"><dt>{{ __('Livraison') }}</dt><dd data-livraison class="text-right"></dd></div>
                        <div class="flex justify-between gap-3 border-t border-neutral-200 pt-3 text-lg font-bold"><dt data-libelle-total>{{ __('Total') }}</dt><dd data-total></dd></div>
                    </dl>
                    <div class="mt-4 border-t border-neutral-200 pt-3">
                        <label for="champ-code" class="block text-sm font-semibold">{{ __('Code de réduction (facultatif)') }}</label>
                        <div class="mt-1 flex gap-2">
                            <input id="champ-code" data-code maxlength="40" autocapitalize="characters" autocomplete="off" class="min-w-0 flex-1 rounded-xl border border-neutral-300 bg-white p-2 text-sm uppercase">
                            <button type="button" data-appliquer-code class="bouton-secondaire">{{ __('Valider') }}</button>
                        </div>
                        <p role="status" data-message-code class="mt-1 text-xs font-semibold" hidden></p>
                        <button type="button" data-retirer-code class="mt-1 text-xs font-semibold text-epice underline" hidden>{{ __('Retirer le code') }}</button>
                    </div>
                </details>
            </aside>

            <form data-formulaire novalidate class="space-y-8 lg:w-3/5">
                <section>
                    <h2 class="text-lg font-bold">{{ __('Contact') }}</h2>
                    <x-champ nom="contact" auto="on" :libelle="__('Téléphone ou e-mail')" :aide="__('Utilisé pour le suivi de votre commande.')" :valeur="$prefill['contact']" class="mt-3"/>
                </section>

                <section>
                    <h2 class="text-lg font-bold">{{ __('Mode de réception') }}</h2>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        @foreach (['delivery' => __('Livraison à Yaoundé'), 'pickup' => __('Retrait en boutique'), 'shipping' => __('Expédition hors de Yaoundé')] as $value => $label)
                            @continue($value === 'pickup' && $pickups->isEmpty())
                            @continue($value === 'shipping' && $shippings->isEmpty())
                            <label class="cursor-pointer rounded-xl border-2 border-neutral-200 p-4 text-center text-sm font-semibold has-checked:border-vert has-checked:bg-creme">
                                <input type="radio" name="fulfillment_method" value="{{ $value }}" @checked($value === 'delivery') class="sr-only"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </section>

                <section>
                    <h2 class="text-lg font-bold">{{ __('Coordonnées') }}</h2>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <x-champ nom="country" auto="country-name" :libelle="__('Pays/région')" :valeur="__('Cameroun')" :fige="true" data-mode="delivery shipping" class="sm:col-span-2"/>
                        <x-champ nom="first_name" auto="given-name" :libelle="__('Prénom')" max="100" :valeur="$prefill['first_name']"/>
                        <x-champ nom="last_name" auto="family-name" :libelle="__('Nom')" max="100" :valeur="$prefill['last_name']"/>
                        <x-champ nom="city" auto="address-level2" :libelle="__('Ville')" valeur="Yaoundé" :fige="true" data-mode="delivery"/>
                        <x-champ nom="neighborhood" auto="address-level3" :libelle="__('Quartier')" max="120" data-mode="delivery" :valeur="$prefill['neighborhood'] ?? ''"/>
                        <x-champ nom="landmark" :libelle="__('Point de repère')" max="255" data-mode="delivery" class="sm:col-span-2" :valeur="$prefill['landmark'] ?? ''"/>
                        <x-champ nom="whatsapp_phone" :valeur="$prefill['whatsapp_phone'] ?? ''" auto="tel" :libelle="__('Contact WhatsApp')" type="tel" max="32" :aide="__('Au cas où nous aurions besoin de vous contacter à propos de votre commande.')" class="sm:col-span-2"/>
                        <x-champ nom="secondary_phone" :valeur="$prefill['secondary_phone'] ?? ''" :libelle="__('2ᵉ numéro ou celui d’un proche')" type="tel" max="32" :facultatif="true" class="sm:col-span-2"/>
                        <x-champ nom="note" :libelle="__('Note pour la commande')" max="1000" :facultatif="true" class="sm:col-span-2"/>
                    </div>
                    @if ($customer)
                        {{-- Toujours décochées : rien n’est gardé ni accepté sans un geste du client. --}}
                        <div class="mt-3 space-y-2 text-sm">
                            <label class="flex gap-2"><input type="checkbox" name="save_profile" value="1" class="mt-1 size-4 accent-vert"> {{ $savedProfile ? __('Remplacer mes coordonnées gardées par celles-ci') : __('Sauvegarder mes coordonnées pour la prochaine fois') }}</label>
                            <label class="flex gap-2"><input type="checkbox" name="offers" value="email" class="mt-1 size-4 accent-vert"> {{ __('Recevoir des offres par e-mail (facultatif)') }}</label>
                            <label class="flex gap-2"><input type="checkbox" name="offers" value="whatsapp" class="mt-1 size-4 accent-vert"> {{ __('Recevoir des offres par WhatsApp (facultatif)') }}</label>
                        </div>
                    @endif
                </section>

                <section data-mode="delivery">
                    <h2 class="text-lg font-bold">{{ __('Zone de livraison') }}</h2>
                    <p class="mt-1 text-sm text-neutral-600">{{ __('La livraison est assurée à Yaoundé uniquement. Les délais sont indicatifs.') }}@if ($zones->contains(fn ($z) => str_contains($z->name, '(exemple)'))) <strong>{{ __('Les zones, tarifs et délais affichés sont des données d’essai.') }}</strong>@endif</p>
                    <fieldset class="mt-3 space-y-2">
                        <legend class="sr-only">{{ __('Choisissez une zone') }}</legend>
                        @forelse ($zones as $zone)
                            <label class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 has-checked:border-vert has-checked:bg-creme">
                                <input type="radio" name="delivery_zone_id" value="{{ $zone->id }}" class="mt-1 size-4 accent-vert">
                                <span class="min-w-0 flex-1 text-sm">
                                    <span class="block font-semibold">{{ $zone->name }}</span>
                                    <span class="block text-xs text-neutral-600">{{ $zone->neighborhoods }}</span>
                                    @if ($zone->delay_text)<span class="block text-xs text-neutral-600">{{ __('Délai annoncé :') }} {{ $zone->delay_text }}</span>@endif
                                    @if ($zone->free_above !== null)<span class="block text-xs text-vert">{{ __('Gratuite dès :prix d’achat', ['prix' => Money::fcfa($zone->free_above)]) }}</span>@endif
                                </span>
                                <span class="shrink-0 text-sm font-bold">{{ Money::fcfa($zone->fee) }}</span>
                            </label>
                        @empty
                            <p class="text-sm font-semibold text-epice">{{ __('Aucune zone de livraison n’est disponible pour le moment.') }}</p>
                        @endforelse
                    </fieldset>
                    <p data-erreur-de="delivery_zone_id" class="mt-1 text-xs font-semibold text-epice" hidden></p>
                    @if ($neighborhoodHelp)
                        <div class="mt-3 rounded-xl bg-creme p-3 text-sm">
                            <p class="font-semibold">{{ __('Votre quartier n’apparaît pas ?') }}</p>
                            <p class="mt-1 text-neutral-700">{{ __('Écrivez-nous : nous vous dirons si nous pouvons vous livrer. Votre panier reste sur cet appareil.') }}</p>
                            <a href="{{ $neighborhoodHelp }}" target="_blank" rel="noopener noreferrer" class="bouton-secondaire mt-2 w-full bg-white">{{ __('Demander sur WhatsApp') }}</a>
                        </div>
                    @endif
                </section>

                @if ($shippings->isNotEmpty())
                    <section data-mode="shipping" hidden>
                        <h2 class="text-lg font-bold">{{ __('Expédition') }}</h2>
                        <p class="mt-1 text-sm text-neutral-600">{{ __('Pour les villes hors de Yaoundé. Le colis part') }} <strong>{{ __('après le paiement') }}</strong>.</p>
                        <fieldset class="mt-3 space-y-2">
                            <legend class="sr-only">{{ __('Choisissez une destination') }}</legend>
                            @foreach ($shippings as $destination)
                                <label class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 has-checked:border-vert has-checked:bg-creme">
                                    <input type="radio" name="shipping_zone_id" value="{{ $destination->id }}" @checked($shippings->count() === 1) @if ($destination->any_city) data-ville-libre @endif class="mt-1 size-4 accent-vert">
                                    <span class="min-w-0 flex-1 text-sm">
                                        <span class="block font-semibold">{{ $destination->name }}</span>
                                        @if ($destination->neighborhoods !== '')<span class="block text-xs text-neutral-600">{{ $destination->neighborhoods }}</span>@endif
                                        @if ($destination->delay_text)<span class="block text-xs text-neutral-600">{{ __('Délai annoncé :') }} {{ $destination->delay_text }}</span>@endif
                                        @if ($destination->free_above !== null)<span class="block text-xs text-vert">{{ __('Gratuite dès :prix d’achat', ['prix' => Money::fcfa($destination->free_above)]) }}</span>@endif
                                    </span>
                                    <span class="shrink-0 text-sm font-bold">{{ Money::fcfa($destination->fee) }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <p data-erreur-de="shipping_zone_id" class="mt-1 text-xs font-semibold text-epice" hidden></p>
                        <div class="mt-3 grid gap-3">
                            <div data-ville-champ><x-champ nom="destination_city" auto="address-level2" :libelle="__('Votre ville')" max="60"/></div>
                            <x-champ nom="shipping_place" :libelle="__('Quartier ou agence où recevoir le colis')" max="120"/>
                        </div>
                    </section>
                @endif

                @if ($pickups->isNotEmpty())
                    <section data-mode="pickup" hidden>
                        <h2 class="text-lg font-bold">{{ __('Point de retrait') }}</h2>
                        <fieldset class="mt-3 space-y-2">
                            <legend class="sr-only">{{ __('Choisissez un point de retrait') }}</legend>
                            @foreach ($pickups as $point)
                                <label class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 has-checked:border-vert has-checked:bg-creme">
                                    <input type="radio" name="pickup_location_id" value="{{ $point->id }}" @checked($loop->first) class="mt-1 size-4 accent-vert">
                                    <span class="min-w-0 flex-1 text-sm">
                                        <span class="block font-semibold">{{ $point->name }}</span>
                                        <span class="block text-xs text-neutral-600">{{ $point->address }}</span>
                                        <span class="block text-xs text-neutral-600">{{ $point->preparation_delay }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-bold">{{ __('GRATUIT') }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <p data-erreur-de="pickup_location_id" class="mt-1 text-xs font-semibold text-epice" hidden></p>
                        <p class="mt-2 text-sm font-semibold">{{ __('Attendez le message « prête au retrait » avant de vous déplacer.') }}</p>
                    </section>
                @endif

                <section>
                    <h2 class="text-lg font-bold">{{ __('Paiement') }}</h2>
                    <p class="mt-1 text-sm text-neutral-600">{{ __('Aucun paiement n’est effectué sur ce site.') }}</p>
                    <fieldset class="mt-3 space-y-2">
                        <legend class="sr-only">{{ __('Choix du paiement') }}</legend>
                        <p data-mode="shipping" class="text-sm font-semibold" hidden>{{ __('Pour une expédition, le paiement se fait d’avance seulement : après notre confirmation, et avant l’envoi.') }}</p>
                        <label data-mode="delivery pickup" class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 text-sm has-checked:border-vert has-checked:bg-creme">
                            <input type="radio" name="payment_choice" value="on_delivery" checked class="mt-1 size-4 accent-vert">
                            <span><span class="block font-semibold">{{ __('Paiement à la livraison ou au retrait') }}</span><span class="block text-xs text-neutral-600">{{ $paymentSentence }}</span></span>
                        </label>
                        <label class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 text-sm has-checked:border-vert has-checked:bg-creme">
                            <input type="radio" name="payment_choice" value="advance" class="mt-1 size-4 accent-vert">
                            <span><span class="block font-semibold">{{ __('Paiement d’avance') }}</span><span class="block text-xs text-neutral-600">{{ __('Les instructions sont données après confirmation de la commande.') }}</span></span>
                        </label>
                    </fieldset>
                </section>

                <section>
                    <h2 class="text-lg font-bold">{{ __('Adresse de facturation') }}</h2>
                    <div class="mt-3 space-y-2 text-sm">
                        <label class="flex gap-2"><input type="radio" name="facturation" value="same" checked class="mt-1 size-4 accent-vert"> <span data-libelle-facturation>{{ __('Identique à l’adresse de livraison') }}</span></label>
                        <label class="flex gap-2"><input type="radio" name="facturation" value="other" class="mt-1 size-4 accent-vert"> {{ __('Utiliser une adresse de facturation différente') }}</label>
                    </div>
                    <div data-facturation-autre class="mt-3 grid gap-3 sm:grid-cols-2" hidden>
                        <div class="sm:col-span-2">
                            <label for="champ-billing-country" class="block text-sm font-semibold">{{ __('Pays/région') }}</label>
                            <select id="champ-billing-country" name="billing_address.country" autocomplete="billing country-name" class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
                                @foreach (['Cameroun', 'Belgique', 'Canada', 'Côte d’Ivoire', 'États-Unis', 'France', 'Gabon', 'Allemagne', 'Royaume-Uni', 'Autre'] as $pays)
                                    <option value="{{ $pays }}">{{ __($pays) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-champ nom="billing_address.first_name" auto="billing given-name" :libelle="__('Prénom')" max="100"/>
                        <x-champ nom="billing_address.last_name" auto="billing family-name" :libelle="__('Nom')" max="100"/>
                        <x-champ nom="billing_address.address" auto="billing street-address" :libelle="__('Adresse ou quartier')" max="255" class="sm:col-span-2"/>
                        <x-champ nom="billing_address.city" auto="billing address-level2" :libelle="__('Ville')" max="100"/>
                        <x-champ nom="billing_address.province" auto="billing address-level1" :libelle="__('Province')" max="100" :facultatif="true"/>
                        <x-champ nom="billing_address.postal_code" auto="billing postal-code" :libelle="__('Code postal')" max="20" :facultatif="true"/>
                        <x-champ nom="billing_address.phone" auto="billing tel" :libelle="__('Téléphone')" type="tel" max="32" :facultatif="true"/>
                    </div>
                </section>

                <section>
                    <p data-erreur role="alert" class="mb-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-epice" hidden></p>
                    @if ($terms)
                        <input type="hidden" name="terms_version" value="{{ $terms->version_id }}">
                        <p class="text-sm">{{ __('En validant, j’accepte les') }} <a href="{{ route('page', 'conditions-de-vente') }}" target="_blank" rel="noopener" class="font-semibold text-vert underline">{{ __('conditions de vente') }}</a>.</p>
                    @else
                        <p class="text-sm text-neutral-600">{{ __('Les conditions de vente ne sont pas encore publiées.') }}</p>
                    @endif
                    @unless ($staffSession)
                        <button data-valider class="bouton-principal mt-3 w-full text-base">{{ __('VALIDER LA COMMANDE') }}</button>
                    @endunless
                </section>
            </form>
        </div>

        <template data-modele-ligne><x-ligne-panier/></template>
    </div>
</x-mise-en-page>
