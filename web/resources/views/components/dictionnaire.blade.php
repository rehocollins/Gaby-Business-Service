@if (app()->getLocale() !== 'fr' && is_file(lang_path(app()->getLocale().'.json')))
    {{-- Dictionnaire des textes affichés par le navigateur. JSON_HEX_TAG : rien ne peut fermer la balise. --}}
    <script type="application/json" id="traductions">{!! json_encode(json_decode(file_get_contents(lang_path(app()->getLocale().'.json'))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
