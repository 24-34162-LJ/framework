{{-- Translations for the browser scripts: t('English text', {p0: value}) returns the text in the current language. --}}
<script>
    window.__i18n = @json(\App\Support\JsTranslations::forLocale(app()->getLocale()), JSON_UNESCAPED_UNICODE);
    window.t = function (text, values) {
        var out = Object.prototype.hasOwnProperty.call(window.__i18n, text) ? window.__i18n[text] : text;
        return values ? out.replace(/:([A-Za-z_]\w*)/g, function (all, name) {
            return Object.prototype.hasOwnProperty.call(values, name) ? String(values[name]) : all;
        }) : out;
    };
</script>
