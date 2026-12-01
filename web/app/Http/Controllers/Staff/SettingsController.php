<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Orders\NewOrderAlert;
use App\Domain\Orders\OrderMessage;
use App\Domain\Settings\Announcement;
use App\Domain\Settings\OrderAlertEmail;
use App\Domain\Settings\PaymentMethods;
use App\Domain\Settings\ShopWhatsapp;
use App\Domain\Staff\ManageStaff;
use App\Domain\Staff\Role;
use App\Mail\ShopMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Réglages de la boutique, réservés au propriétaire. */
class SettingsController extends StaffController
{
    public function show(ManageStaff $staff): Response
    {
        $number = ShopWhatsapp::current();

        return $this->page('equipe.reglages', [
            'number' => $number,
            'members' => $staff->members(),
            'invitations' => $staff->invitations(),
            'disabled' => $staff->disabledMembers(),
            'announcementFr' => Announcement::stored('fr'),
            'announcementEn' => Announcement::stored('en'),
            'test' => $number === null ? null : OrderMessage::whatsappLink($number, 'Essai du numéro de la boutique Gaby Business & Services.'),
            'email' => OrderAlertEmail::current(),
            'paymentConfirmed' => PaymentMethods::confirmed(),
            'canSend' => NewOrderAlert::canSend(),
        ]);
    }

    public function invite(Request $request, ManageStaff $staff): RedirectResponse
    {
        $request->validate(['confirm_staff' => ['accepted']], ['confirm_staff.accepted' => __('Cochez la confirmation : cette personne pourra voir les commandes et les coordonnées des clients.')]);
        $name = $this->string($request->input('staff_name'));
        $email = $this->string($request->input('staff_email'));

        return $this->attempt(
            fn () => $staff->invite($request->user()->id, $name, $email, $this->string($request->input('staff_role'))),
            'Invitation créée. Envoyez-lui le lien ci-dessous.',
            // Le lien est montré une seule fois : la boutique n'en garde qu'une empreinte.
            fn (string $token) => redirect()->to(route('staff.settings').'#equipe')->with('invitation', [
                'url' => route('staff.invitation', $token), 'name' => trim($name), 'email' => mb_strtolower(trim($email)),
            ]),
        );
    }

    public function cancelInvitation(Request $request, int $invitation, ManageStaff $staff): RedirectResponse
    {
        return $this->attempt(fn () => $staff->cancel($request->user()->id, $invitation), 'Invitation annulée : son lien ne marche plus.');
    }

    public function member(Request $request, int $member, ManageStaff $staff): RedirectResponse
    {
        $role = $this->string($request->input('role'));

        return $this->attempt(
            fn () => $staff->changeRole($request->user()->id, $member, $role),
            $role === Role::Customer->value ? 'Accès retiré : effet immédiat.' : 'Droits enregistrés. La personne doit se reconnecter.',
        );
    }

    public function account(Request $request, int $member, ManageStaff $staff): RedirectResponse
    {
        $disable = $request->input('compte') === 'desactiver';

        return $this->attempt(
            fn () => $staff->setDisabled($request->user()->id, $member, $disable),
            $disable ? 'Compte désactivé : cette personne ne peut plus se connecter.' : 'Compte réactivé.',
        );
    }

    public function announcement(Request $request, Announcement $announcement): RedirectResponse
    {
        $french = $this->string($request->input('announcement'));

        return $this->attempt(
            fn () => $announcement->set($request->user()->id, $french, $this->string($request->input('announcement_en'))),
            trim($french) === '' ? 'Annonce retirée.' : 'Annonce publiée : elle est visible dans la boutique.',
        );
    }

    public function payment(Request $request, PaymentMethods $payments): RedirectResponse
    {
        return $this->attempt(
            fn () => $payments->set($request->user()->id, (array) $request->input('methods', [])),
            'Moyens de paiement enregistrés : ils sont annoncés aux clients.',
        );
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
