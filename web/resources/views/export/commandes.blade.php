{{-- Relevé des commandes mis en PDF (OrderPdf). Mise en page par tableaux : dompdf ne connaît pas flex. --}}
@php
    use App\Domain\Orders\OrderExport;
    use App\Domain\Orders\OrderMessage;
    use App\Domain\Orders\OrderStatus;
    use App\Domain\Payments\Balance;
    use App\Support\Money;

    $modes = ['delivery' => 'Livraison', 'shipping' => 'Expédition', 'pickup' => 'Retrait'];
    $jours = collect($orders)->groupBy(fn ($ligne) => OrderExport::localTime($ligne['order']->created_at)->format('Y-m-d'));
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Relevé des commandes — Gaby Business &amp; Services</title>
    <style>
        @page { margin: 34px 34px 52px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5px; line-height: 1.35; color: #1f2933; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; padding: 0; text-align: left; }
        .droite { text-align: right; }
        .titre { font-size: 17px; font-weight: bold; color: #174a2f; line-height: 1.2; }
        .discret { color: #5f6b66; }
        .bande { height: 5px; background: #174a2f; margin-top: 12px; }
        .filet { height: 2px; background: #e8a317; }
        .resume { margin-top: 12px; }
        .resume td { width: 25%; background: #fff8ec; border: 3px solid #ffffff; padding: 7px 9px; }
        .resume .chiffre { font-size: 12.5px; font-weight: bold; color: #174a2f; }
        .prive { margin-top: 8px; color: #7a2416; font-weight: bold; }
        .jour { margin: 15px 0 0; font-size: 11px; color: #174a2f; border-bottom: 1px solid #e8a317; padding-bottom: 3px; page-break-after: avoid; }
        .commande { margin-top: 8px; border: 1px solid #d9ded9; page-break-inside: avoid; }
        .commande .entete td { background: #174a2f; color: #ffffff; padding: 5px 8px; }
        .commande .numero { font-size: 10px; font-weight: bold; }
        .corps { padding: 6px 8px 7px; }
        .rubrique { font-size: 7px; font-weight: bold; color: #7a2416; text-transform: uppercase; }
        .articles { margin-top: 5px; }
        .articles th { font-size: 7px; text-transform: uppercase; color: #5f6b66; border-bottom: 1px solid #d9ded9; padding: 2px 0; }
        .articles td { border-bottom: 1px solid #eef0ee; padding: 2.5px 0; }
        .articles .droite { white-space: nowrap; padding-left: 8px; }
        .montants { margin-top: 4px; text-align: right; }
        .suivi { margin-top: 5px; background: #f3f5f3; padding: 4px 6px; }
        .pied { position: fixed; bottom: -30px; left: 0; right: 90px; font-size: 7.5px; color: #5f6b66; border-top: 1px solid #d9ded9; padding-top: 5px; }
    </style>
</head>
<body>
    <div class="pied">Gaby Business &amp; Services · Relevé des commandes · Document confidentiel</div>

    <table>
        <tr>
            <td style="width: 52%"><img src="{{ $logo }}" alt="Gaby Business &amp; Services" style="width: 215px; height: 63px"></td>
            <td class="droite">
                <div class="titre">Relevé des commandes</div>
                <div style="font-size: 9.5px; font-weight: bold">{{ $period }}</div>
                <div class="discret">Édité le {{ now('Africa/Douala')->format('d/m/Y à H:i') }} (heure du Cameroun)</div>
                @if ($orders !== [])
                    <div class="discret">Commandes du {{ OrderExport::localTime($orders[0]['order']->created_at)->format('d/m/Y') }} au {{ OrderExport::localTime(end($orders)['order']->created_at)->format('d/m/Y') }}</div>
                @endif
            </td>
        </tr>
    </table>
    <div class="bande"></div>
    <div class="filet"></div>

    <table class="resume">
        <tr>
            <td><div class="rubrique">Commandes</div><div class="chiffre">{{ $totals['count'] }}</div><div class="discret">{{ match (true) { $totals['cancelled'] === 0 => 'aucune annulée', $totals['cancelled'] === 1 => 'dont 1 annulée', default => 'dont '.$totals['cancelled'].' annulées' } }}</div></td>
            <td><div class="rubrique">Montant des commandes</div><div class="chiffre">{{ Money::fcfa($totals['amount']) }}</div><div class="discret">hors annulées</div></td>
            <td><div class="rubrique">Déjà encaissé</div><div class="chiffre">{{ Money::fcfa($totals['paid']) }}</div></td>
            <td><div class="rubrique">Reste à encaisser</div><div class="chiffre">{{ Money::fcfa($totals['due']) }}</div>@if ($totals['refund'] > 0)<div style="color: #7a2416">À rembourser : {{ Money::fcfa($totals['refund']) }}</div>@endif</td>
        </tr>
    </table>
    <div class="prive">Ce document contient les coordonnées de vos clients : gardez-le en lieu sûr et ne le partagez pas.</div>

    @forelse ($jours as $jour => $lignes)
        <h2 class="jour">{{ ucfirst(\Carbon\CarbonImmutable::parse($jour)->locale('fr')->isoFormat('dddd Do MMMM YYYY')) }} · {{ $lignes->count() }} {{ $lignes->count() > 1 ? 'commandes' : 'commande' }}</h2>
        @foreach ($lignes as $ligne)
            @php
                ['order' => $o, 'items' => $articles, 'steps' => $etapes, 'cancelReason' => $motif] = $ligne;
                $solde = Balance::of($o);
                $passee = OrderExport::localTime($o->created_at);
            @endphp
            <div class="commande">
                <table class="entete">
                    <tr>
                        <td><span class="numero">{{ $o->number }}</span> &nbsp; passée le {{ $passee->format('d/m/Y à H:i') }}</td>
                        <td class="droite"><strong>{{ OrderStatus::from($o->status)->label($o->fulfillment_method) }}</strong></td>
                    </tr>
                </table>
                <div class="corps">
                    <table>
                        <tr>
                            <td style="width: 46%; padding-right: 10px">
                                <div class="rubrique">Client</div>
                                <strong>{{ $o->first_name }} {{ $o->last_name }}</strong><br>
                                WhatsApp : {{ $o->whatsapp_phone }}@if ($o->secondary_phone) · 2e numéro : {{ $o->secondary_phone }}@endif<br>
                                {{ $o->contact }}<br>
                                <span class="discret">{{ $o->user_id === null ? 'Commande sans compte' : 'Avec compte' }}</span>
                            </td>
                            <td>
                                <div class="rubrique">{{ $modes[$o->fulfillment_method] }}</div>
                                @if ($o->fulfillment_method === 'pickup')
                                    <strong>{{ $o->pickup_name }}</strong><br>{{ $o->pickup_address }}
                                @else
                                    <strong>{{ $o->delivery_zone_name }}</strong><br>
                                    {{ $o->city }} · {{ $o->neighborhood }}
                                    @if ($o->landmark)<br>Repère : {{ $o->landmark }}@endif
                                @endif
                            </td>
                        </tr>
                    </table>

                    <table class="articles">
                        <tr><th>Article</th><th class="droite">Qté</th><th class="droite">Prix</th><th class="droite">Total</th></tr>
                        @foreach ($articles as $article)
                            <tr>
                                <td>{{ $article->product_name }}@if ($article->variant_label !== 'Standard') ({{ $article->variant_label }})@endif</td>
                                <td class="droite">{{ $article->quantity }}</td>
                                <td class="droite">{{ Money::fcfa((int) $article->unit_price) }}</td>
                                <td class="droite">{{ Money::fcfa((int) $article->total) }}</td>
                            </tr>
                        @endforeach
                    </table>

                    <div class="montants">
                        Sous-total : {{ Money::fcfa((int) $o->subtotal) }} · @if ((int) $o->discount_amount > 0)Réduction ({{ $o->discount_code }}) : −{{ Money::fcfa((int) $o->discount_amount) }} · @endif{{ $o->fulfillment_method === 'shipping' ? 'Expédition' : 'Livraison' }} : {{ Money::fcfa((int) $o->delivery_fee) }} · <strong>Total : {{ Money::fcfa((int) $o->total) }}</strong><br>
                        @if ((int) $o->returned_amount > 0)Rendu (retours) : {{ Money::fcfa((int) $o->returned_amount) }} · @endif
                        Payé : {{ Money::fcfa((int) $o->amount_paid) }} ·
                        @if ($solde < 0)
                            <strong style="color: #7a2416">À rembourser : {{ Money::fcfa(-$solde) }}</strong>
                        @else
                            <strong>Reste : {{ Money::fcfa($solde) }}</strong>
                        @endif
                    </div>

                    <div>Paiement choisi : {{ OrderMessage::paymentChoice($o) }}</div>
                    @if ($o->note)<div>Note du client : {{ $o->note }}</div>@endif
                    @if ($o->status === 'cancelled')<div style="color: #7a2416">Motif d’annulation : {{ $motif ?: 'non précisé' }}</div>@endif

                    <div class="suivi">
                        <strong>Suivi :</strong> Passée le {{ $passee->format('d/m/Y à H:i') }}
                        @foreach ($etapes as $etape)
                            → {{ OrderStatus::from($etape['status'])->label($o->fulfillment_method) }} le {{ $etape['at']->format('d/m/Y à H:i') }}
                        @endforeach
                        @if ($o->status === 'pending' && $o->expires_at)
                            · à confirmer avant le {{ OrderExport::localTime($o->expires_at)->format('d/m/Y à H:i') }}
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    @empty
        <p style="margin-top: 20px; font-size: 11px">Aucune commande sur cette période.</p>
    @endforelse
</body>
</html>
