<?php

namespace App\Domain\Pages;

/**
 * Mise en forme volontairement limitée : « ## Titre », « - élément de liste », **gras**, et des
 * paragraphes séparés par une ligne vide. Tout le texte est d'abord échappé : aucun HTML, aucun lien.
 */
final class PageText
{
    public static function html(string $text): string
    {
        $html = '';
        $paragraph = [];
        $items = [];
        $inline = fn (string $line) => preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($line));
        $close = function () use (&$html, &$paragraph, &$items) {
            if ($paragraph !== []) {
                $html .= '<p>'.implode('<br>', $paragraph).'</p>';
                $paragraph = [];
            }
            if ($items !== []) {
                $html .= '<ul><li>'.implode('</li><li>', $items).'</li></ul>';
                $items = [];
            }
        };

        foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
            $line = trim($line);
            if ($line === '') {
                $close();
            } elseif (str_starts_with($line, '## ')) {
                $close();
                $html .= '<h2>'.$inline(substr($line, 3)).'</h2>';
            } elseif (str_starts_with($line, '- ')) {
                if ($paragraph !== []) {
                    $close();
                }
                $items[] = $inline(substr($line, 2));
            } else {
                if ($items !== []) {
                    $close();
                }
                $paragraph[] = $inline($line);
            }
        }
        $close();

        return $html;
    }
}
