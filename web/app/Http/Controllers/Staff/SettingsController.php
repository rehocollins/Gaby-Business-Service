<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Orders\NewOrderAlert;
use App\Domain\Orders\OrderMessage;
use App\Domain\Settings\OrderAlertEmail;
use App\Domain\Settings\ShopWhatsapp;
use App\Mail\ShopMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Réglages de la boutique, réservés au propriétaire. */
class SettingsController extends StaffController
{
    public function show(): Response
    {
        $number = ShopWhatsapp::current();

        return $this->page('equipe.reglages', [
            'number' => $number,
            'test' => $number === null ? null : OrderMessage::whatsappLink($number, 'Essai du numéro de la boutique Gaby Business & Services.'),
            'email' => OrderAlertEmail::current(),
            'canSend' => NewOrderAlert::canSend(),
        ]);
    }

    public function email(Request $request, OrderAlertEmail $alert): RedirectResponse
    {
        $request->validate(['confirm_email' => ['accepted']], ['confirm_email.accepted' => 'Cochez la confirmation : cette adresse recevra les coordonnées des clients.']);
        $input = $this->string($request->input('email'));

        return $this->attempt(
            fn () => $alert->set($request->user()->id, $input),
            match (true) {
                trim($input) === '' => 'Adresse retirée : plus aucun e-mail de commande.',
                NewOrderAlert::canSend() => 'Adresse enregistrée. Envoyez-vous un e-mail d’essai.',
                default => 'Adresse enregistrée. L’envoi reste à configurer sur le serveur avant de recevoir des e-mails.',
            },
        );
    }

    /** L'essai part vers l'adresse ENREGISTRÉE seulement : ce bouton ne sert pas à écrire à n'importe qui. */
    public function testEmail(): RedirectResponse
    {
        $to = OrderAlertEmail::current();
        if ($to === null || ! NewOrderAlert::canSend()) {
            return back()->withErrors(['email' => $to === null ? 'Enregistrez d’abord une adresse.' : 'L’envoi d’e-mails n’est pas encore configuré sur ce serveur.']);
        }
        try {
            Mail::to($to)->send(new ShopMail('Essai : e-mails de commandes Gaby', 'Si vous lisez ce message, la boutique peut vous envoyer les nouvelles commandes.'));
        } catch (Throwable $e) {
            report($e); // le détail (qui peut citer le compte d'envoi) reste dans le journal du serveur

            return back()->withErrors(['email' => 'L’envoi a échoué. Vérifiez les lignes MAIL_ du fichier .env, puis réessayez.']);
        }

        return back()->with('succes', 'E-mail d’essai envoyé. Regardez votre boîte, et les indésirables.');
    }

    public function whatsapp(Request $request, ShopWhatsapp $whatsapp): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Cochez la confirmation : les clients enverront leurs commandes à ce numéro.']);
        $input = $this->string($request->input('numero'));

        return $this->attempt(
            fn () => $whatsapp->set($request->user()->id, $input),
            trim($input) === '' ? 'Numéro retiré.' : 'Numéro enregistré. Testez-le avec le bouton ci-dessous.',
        );
    }
}
