/**
 * Sends each password field as the hex of its UTF-8 bytes.
 *
 * The host's firewall reads every posted field for attack patterns and
 * refuses some strong passwords (a dollar sign, letters, a parenthesis looks
 * like PHP to it). Hex is only 0-9a-f, which matches nothing.
 *
 * An <input name="pass" data-send-as-hex> is posted as pass_hex, and pass is
 * not posted. Input\PasswordField reads either on the server.
 *
 * This changes only what goes on the wire. It uses the form's "formdata"
 * event, so the field on the page keeps its name and its value, and a
 * password manager saves what was typed. It is not encryption: TLS does that.
 * A browser without this script, or without the event, posts the plain field
 * as before.
 */
(function () {
    'use strict';

    if (typeof TextEncoder === 'undefined' || typeof FormDataEvent === 'undefined') {
        return;
    }

    function hexOf(text) {
        var bytes = new TextEncoder().encode(text);
        var hex = '';
        for (var i = 0; i < bytes.length; i++) {
            hex += (bytes[i] < 16 ? '0' : '') + bytes[i].toString(16);
        }
        return hex;
    }

    document.addEventListener('formdata', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        var fields = form.querySelectorAll('input[data-send-as-hex][name]');
        for (var i = 0; i < fields.length; i++) {
            var name = fields[i].name;
            if (!event.formData.has(name)) {
                continue;
            }
            event.formData.set(name + '_hex', hexOf(fields[i].value));
            event.formData.delete(name);
        }
    });
})();
