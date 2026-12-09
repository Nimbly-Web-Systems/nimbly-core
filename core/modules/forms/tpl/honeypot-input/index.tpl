<input type="hidden" name="form_timestamp" value="[#date fmt=U#]">
<div class="form-control my-6" id="[#honeypot.field_name#]-field">
    <label for="[#honeypot.field_name#]" class="label">
        <span class="label-text">Company address</span>
    </label>
    <input type="text" value="" name="[#honeypot.field_name#]" placeholder="" required
        autocomplete="new-password"
        autocapitalize="off"
        autocorrect="off"
        spellcheck="false"
        tabindex="-1"
        x-init="form_data.[#honeypot.field_name#] = ''"
        x-model="form_data.[#honeypot.field_name#]"
        id="[#honeypot.field_name#]"
        class="input input-bordered w-full bg-neutral-50"
    />
</div>

<script>
(function () {
    // The field right before this script, so a page with several forms hides each one
    const el = document.currentScript && document.currentScript.previousElementSibling;
    if (el) {
        // Hidden in place (clipped to nothing), not moved far off-screen: an offset field widens the page
        // as soon as the form sits in a mirrored or transformed container, such as the back of a flip card
        el.style.cssText += ';position:absolute;width:1px;height:1px;margin:0;padding:0;overflow:hidden;clip-path:inset(50%);opacity:0;pointer-events:none';

        window.setTimeout(function () {
            const input = el.querySelector('input');
            if (input) {
                input.removeAttribute('required');
            }
        }, 4000);
    }
})();
</script>
