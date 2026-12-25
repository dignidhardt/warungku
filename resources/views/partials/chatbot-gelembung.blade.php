@if (currentWarung() !== null && ! request()->routeIs('chatbot.index'))
<button type="button" id="chatbot-gelembung" class="chatbot-gelembung" aria-label="Buka Chatbot" aria-expanded="false" title="Chatbot">
    <svg width="26" height="26" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
</button>
@include('chatbot._panel', ['selaluTerbuka' => false])
<script>
(function () {
    'use strict';
    var gelembung = document.getElementById('chatbot-gelembung');
    var panel = document.getElementById('chatbot-panel');
    if (gelembung && panel) {
        gelembung.addEventListener('click', function () {
            var buka = panel.hidden;
            panel.hidden = !buka;
            gelembung.setAttribute('aria-expanded', buka ? 'true' : 'false');
            if (buka) {
                panel.dispatchEvent(new CustomEvent('chatbot:dibuka'));
            }
        });
        var tutup = document.getElementById('chatbot-tutup');
        if (tutup) { tutup.addEventListener('click', function () { panel.hidden = true; gelembung.setAttribute('aria-expanded', 'false'); }); }
        document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !panel.hidden) { panel.hidden = true; gelembung.setAttribute('aria-expanded', 'false'); } });
    }
})();
</script>
@endif
