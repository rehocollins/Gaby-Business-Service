<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Un e-mail en texte simple de la boutique à son équipe. Aucun HTML : rien de saisi n'est interprété. */
class ShopMail extends Mailable
{
    public function __construct(public string $titre, public string $corps) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->titre);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.texte');
    }
}
