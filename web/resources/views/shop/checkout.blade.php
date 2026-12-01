@php use App\Support\Money; @endphp

<x-mise-en-page titre="Livraison et validation">
    <div class="conteneur" data-page-commande data-devis="{{ route('cart.quote', [], false) }}" data-envoi="{{ route('checkout.preview', [], false) }}">
        <h1 class="pt-6 text-2xl font-bold">Livraison et validation</h1>
        <p class="mt-2 rounded-xl bg-creme p-3 text-sm">Dans la version finale, la connexion Google sera demandée avant la validation. <strong>Pour l’essai, saisissez des informations inventées.</strong></p>
        <noscript><p class="mt-4 rounded-xl bg-creme p-4">Cette page a besoin de JavaScript.</p></noscript>

        <div data-vide class="mt-6 rounded-xl border border-dashed border-neutral-300 p-10 text-center" hidden>
            <p class="font-semibold">Votre panier est vide.</p>
            <a href="{{ route('search') }}" class="bouton-principal mt-4">Voir les produits</a>
        </div>

        <div data-contenu class="mt-6 flex flex-col gap-8 lg:flex-row-reverse lg:items-start" hidden>
            {{-- Récapitulatif : en haut et repliable sur téléphone, à droite sur ordinateur --}}
            <aside class="lg:sticky lg:top-36 lg:w-2/5">
                <details data-recapitulatif class="rounded-2xl border border-neutral-200 bg-neutral-50 p-4">
                    <summary class="flex cursor-pointer justify-between gap-3 font-bold"><span>Résumé de la commande ▾</span><span data-total-resume></span></summary>
                    <ul data-lignes class="mt-2 divide-y divide-neutral-200"></ul>
                    <a href="{{ route('cart') }}" class="text-sm text-vert underline">Modifier le panier</a>
                    <div class="mt-4 flex gap-2">
                        <input disabled placeholder="Code de réduction (bientôt)" aria-label="Code de réduction (bientôt)" class="min-w-0 flex-1 rounded-xl border border-neutral-300 bg-neutral-100 p-3 text-sm">
                        <button type="button" disabled class="bouton-secondaire">Valider</button>
                    </div>
                    <dl class="mt-4 space-y-2 border-t border-neutral-200 pt-4 text-sm">
                        <div class="flex justify-between gap-3"><dt>Sous-total · <span data-nombre>0</span> article(s)</dt><dd data-sous-total></dd></div>
                        <div class="flex justify-between gap-3"><dt>Livraison</dt><dd data-livraison class="text-right"></dd></div>
                        <div class="flex justify-between gap-3 border-t border-neutral-200 pt-3 text-lg font-bold"><dt data-libelle-total>Total</dt><dd data-total></dd></div>
                    </dl>
                </details>
            </aside>

            <form data-formulaire novalidate class="space-y-8 lg:w-3/5">
                <section>
                    <h2 class="text-lg font-bold">Contact</h2>
                    <x-champ nom="contact" auto="on" libelle="Téléphone ou e-mail" aide="Utilisé pour le suivi de votre commande." class="mt-3"/>
                    <label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" name="offres_email" class="mt-1 size-4 accent-vert"> Envoyez-moi les offres par e-mail.</label>
                </section>

                <section>
                    <h2 class="text-lg font-bold">Mode de réception</h2>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        @foreach (['delivery' => 'Livraison à domicile', 'pickup' => 'Retrait en boutique'] as $value => $label)
                            @continue($value === 'pickup' && $pickups->isEmpty())
                            <label class="cursor-pointer rounded-xl border-2 border-neutral-200 p-4 text-center text-sm font-semibold has-checked:border-vert has-checked:bg-creme">
                                <input type="radio" name="fulfillment_method" value="{{ $value }}" @checked($value === 'delivery') class="sr-only"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </section>

                <section>
                    <h2 class="text-lg font-bold">Coordonnées</h2>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <x-champ nom="country" auto="country-name" libelle="Pays/région" valeur="Cameroun" :fige="true" data-mode="delivery" class="sm:col-span-2"/>
                        <x-champ nom="first_name" auto="given-name" libelle="Prénom" max="100"/>
                        <x-champ nom="last_name" auto="family-name" libelle="Nom" max="100"/>
                        <x-champ nom="city" auto="address-level2" libelle="Ville" valeur="Yaoundé" :fige="true" data-mode="delivery"/>
                        <x-champ nom="neighborhood" auto="address-level3" libelle="Quartier" max="120" data-mode="delivery"/>
                        <x-champ nom="landmark" libelle="Point de repère" max="255" data-mode="delivery" class="sm:col-span-2"/>
                        <x-champ nom="whatsapp_phone" auto="tel" libelle="Contact WhatsApp" type="tel" max="32" aide="Au cas où nous aurions besoin de vous contacter à propos de votre commande." class="sm:col-span-2"/>
                        <x-champ nom="secondary_phone" libelle="2ᵉ numéro ou celui d’un proche" type="tel" max="32" :facultatif="true" class="sm:col-span-2"/>
                        <x-champ nom="note" libelle="Note pour la commande" max="1000" :facultatif="true" class="sm:col-span-2"/>
                    </div>
                    <label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" name="sauvegarder" class="mt-1 size-4 accent-vert"> Sauvegarder mes coordonnées pour la prochaine fois</label>
                    <label class="mt-2 flex items-start gap-2 text-sm"><input type="checkbox" name="offres_whatsapp" class="mt-1 size-4 accent-vert"> Recevoir les offres et rappels Gaby sur WhatsApp</label>
                </section>

                <section data-mode="delivery">
                    <h2 class="text-lg font-bold">Zone de livraison</h2>
                    <p class="mt-1 text-sm text-neutral-600">La livraison est assurée à Yaoundé uniquement. Les zones, tarifs et délais sont des données d’essai ; les délais sont indicatifs.</p>
                    <fieldset class="mt-3 space-y-2">
                        <legend class="sr-only">Choisissez une zone</legend>
                        @forelse ($zones as $zone)
                            <label class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 has-checked:border-vert has-checked:bg-creme">
                                <input type="radio" name="delivery_zone_id" value="{{ $zone->id }}" class="mt-1 size-4 accent-vert">
                                <span class="min-w-0 flex-1 text-sm">
                                    <span class="block font-semibold">{{ $zone->name }}</span>
                                    <span class="block text-xs text-neutral-600">{{ $zone->neighborhoods }}</span>
                                    @if ($zone->delay_text)<span class="block text-xs text-neutral-600">Délai annoncé : {{ $zone->delay_text }}</span>@endif
                                    @if ($zone->free_above !== null)<span class="block text-xs text-vert">Gratuite dès {{ Money::fcfa($zone->free_above) }} d’achat</span>@endif
                                </span>
                                <span class="shrink-0 text-sm font-bold">{{ Money::fcfa($zone->fee) }}</span>
                            </label>
                        @empty
                            <p class="text-sm font-semibold text-epice">Aucune zone de livraison n’est disponible pour le moment.</p>
                        @endforelse
                    </fieldset>
                    <p data-erreur-de="delivery_zone_id" class="mt-1 text-xs font-semibold text-epice" hidden></p>
                    <p class="mt-2 text-xs text-neutral-600">Votre quartier n’apparaît pas ? Le contact WhatsApp sera ajouté ici.</p>
                </section>

                @if ($pickups->isNotEmpty())
                    <section data-mode="pickup" hidden>
                        <h2 class="text-lg font-bold">Point de retrait</h2>
                        <fieldset class="mt-3 space-y-2">
                            <legend class="sr-only">Choisissez un point de retrait</legend>
                            @foreach ($pickups as $point)
                                <label class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 has-checked:border-vert has-checked:bg-creme">
                                    <input type="radio" name="pickup_location_id" value="{{ $point->id }}" @checked($loop->first) class="mt-1 size-4 accent-vert">
                                    <span class="min-w-0 flex-1 text-sm">
                                        <span class="block font-semibold">{{ $point->name }}</span>
                                        <span class="block text-xs text-neutral-600">{{ $point->address }}</span>
                                        <span class="block text-xs text-neutral-600">{{ $point->preparation_delay }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-bold">GRATUIT</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <p data-erreur-de="pickup_location_id" class="mt-1 text-xs font-semibold text-epice" hidden></p>
                        <p class="mt-2 text-sm font-semibold">Attendez le message « prête au retrait » avant de vous déplacer.</p>
                    </section>
                @endif

                <section>
                    <h2 class="text-lg font-bold">Paiement</h2>
                    <p class="mt-1 text-sm text-neutral-600">Aucun paiement n’est effectué sur ce site.</p>
                    <fieldset class="mt-3 space-y-2">
                        <legend class="sr-only">Choix du paiement</legend>
                        <label class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 text-sm has-checked:border-vert has-checked:bg-creme">
                            <input type="radio" name="payment_choice" value="on_delivery" checked class="mt-1 size-4 accent-vert">
                            <span><span class="block font-semibold">Paiement à la livraison ou au retrait</span><span class="block text-xs text-neutral-600">Espèces, Orange Money ou MTN MoMo (moyens à confirmer).</span></span>
                        </label>
                        <label class="flex cursor-pointer gap-3 rounded-xl border-2 border-neutral-200 p-3 text-sm has-checked:border-vert has-checked:bg-creme">
                            <input type="radio" name="payment_choice" value="advance" class="mt-1 size-4 accent-vert">
                            <span><span class="block font-semibold">Paiement d’avance</span><span class="block text-xs text-neutral-600">Les instructions sont données après confirmation de la commande.</span></span>
                        </label>
                    </fieldset>
                </section>

                <section>
                    <h2 class="text-lg font-bold">Adresse de facturation</h2>
                    <div class="mt-3 space-y-2 text-sm">
                        <label class="flex gap-2"><input type="radio" name="facturation" value="same" checked class="mt-1 size-4 accent-vert"> <span data-libelle-facturation>Identique à l’adresse de livraison</span></label>
                        <label class="flex gap-2"><input type="radio" name="facturation" value="other" class="mt-1 size-4 accent-vert"> Utiliser une adresse de facturation différente</label>
                    </div>
                    <div data-facturation-autre class="mt-3 grid gap-3 sm:grid-cols-2" hidden>
                        <div class="sm:col-span-2">
                            <label for="champ-billing-country" class="block text-sm font-semibold">Pays/région</label>
                            <select id="champ-billing-country" name="billing_address.country" autocomplete="billing country-name" class="mt-1 w-full rounded-xl border border-neutral-300 bg-white p-3 text-sm">
                                @foreach (['Cameroun', 'Belgique', 'Canada', 'Côte d’Ivoire', 'États-Unis', 'France', 'Gabon', 'Allemagne', 'Royaume-Uni', 'Autre'] as $pays)
                                    <option>{{ $pays }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-champ nom="billing_address.first_name" auto="billing given-name" libelle="Prénom" max="100"/>
                        <x-champ nom="billing_address.last_name" auto="billing family-name" libelle="Nom" max="100"/>
                        <x-champ nom="billing_address.address" auto="billing street-address" libelle="Adresse ou quartier" max="255" class="sm:col-span-2"/>
                        <x-champ nom="billing_address.city" auto="billing address-level2" libelle="Ville" max="100"/>
                        <x-champ nom="billing_address.province" auto="billing address-level1" libelle="Province" max="100" :facultatif="true"/>
                        <x-champ nom="billing_address.postal_code" auto="billing postal-code" libelle="Code postal" max="20" :facultatif="true"/>
                        <x-champ nom="billing_address.phone" auto="billing tel" libelle="Téléphone" type="tel" max="32" :facultatif="true"/>
                    </div>
                </section>

                <section>
                    <p data-erreur role="alert" class="mb-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-epice" hidden></p>
                    <p class="text-sm">En validant, j’accepte les conditions de vente <span class="text-neutral-500">(à rédiger)</span>.</p>
                    <button data-valider class="bouton-principal mt-3 w-full text-base">VALIDER LA COMMANDE</button>
                    <p class="mt-2 text-center text-xs text-neutral-500">Aperçu : la validation contrôle la saisie, sans rien enregistrer ni envoyer.</p>
                    <p class="mt-1 text-center text-xs text-neutral-500">Conditions générales et politiques : à rédiger.</p>
                </section>
            </form>
        </div>

        <section data-confirmation class="mx-auto mt-6 max-w-xl rounded-2xl border border-neutral-200 p-6" tabindex="-1" hidden>
            <h2 class="text-xl font-bold text-vert">Saisie valide ✓</h2>
            <p class="mt-2 text-sm"><strong>Aperçu seulement : aucune commande n’a été créée et aucun message n’a été envoyé.</strong></p>
            <p class="mt-4 text-sm">Voici à quoi ressemblerait le message WhatsApp :</p>
            <pre data-message class="mt-2 whitespace-pre-wrap rounded-xl bg-creme p-4 text-xs"></pre>
            <button type="button" disabled class="bouton-principal mt-4 w-full">Envoyer sur WhatsApp (bientôt)</button>
            <a href="{{ route('home') }}" class="mt-3 block text-center text-sm text-vert underline">Retour à la boutique</a>
        </section>

        <template data-modele-ligne><x-ligne-panier/></template>
    </div>
</x-mise-en-page>
