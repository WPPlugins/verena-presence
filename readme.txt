=== Verena Presence ===
Contributors: hiddely
Tags: captcha, spam, bot protection, contact form 7, woocommerce
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stop bots on your forms without puzzles. Visitors prove they are a real person with their phone.

== Description ==

Verena Presence is a bot check without puzzles. There are no images to click and no text to type. Instead, it uses the security hardware in the visitor's phone to confirm that a real person is there based on a fingerprint, passcode or tap. This way, bots cannot circumvent it.

It suits places where you really need to know a human is present: sign-ups, logins, contact forms, checkouts, and limited releases.

= How it works =

* The visitor needs an iPhone or an Android phone. The visitor does not need to install anything.
* On an iPhone, the check runs in the Verena App Clip. It opens straight from the page.
* On Android, the check uses the phone's built-in passkey support (FIDO2).
* On a computer, the visitor scans a QR code and finishes the check on their phone.
* The phone's hardware attests that the request comes from a real device. Your form then gets a one-time token, and your server checks it with Verena.

= Privacy =

Verena can't track visitors across websites. The phone sends a zero-knowledge proof, which shows that the device is genuine, without saying which device it is. The phone's requests also go through an anonymous relay, which hides where they come from. Verena runs in its own iframe and never receives what visitors type into your forms.

= Features =

* **One-click setup.** "Connect to Verena" creates keys for your site and saves them. Verena requires an account but has a generous free tier for websites.
* **WordPress forms.** Login, registration, lost password and comments.
* **Contact Form 7.** Add the `[verena]` tag to a form.
* **WPForms.** Add the "Verena human check" field.
* **WooCommerce.** The classic checkout, plus My Account login, registration and lost password.
* **Any other form.** Use the Verena block or the `[verena]` shortcode, and check it with `verena_verify_request()`.
* **No lost form data on iPhone.** The App Clip sends visitors back in a new tab. The plugin fills the form in again for them. Their input waits on your own server for a few minutes, encrypted. Passwords, card numbers, bank details and PINs are left out, and you can switch the feature off in the settings.
* **Safe by default.** If Verena can't be reached, forms wait rather than let bots through. You can change this.

= For developers =

    // In your form:
    verena_widget( array( 'form' => 'newsletter' ) );

    // Where you handle it:
    $ok = verena_verify_request();
    if ( is_wp_error( $ok ) ) {
        wp_die( esc_html( $ok->get_error_message() ) );
    }

Filters: `verena_verify_result`, `verena_skip_check`, `verena_draft_sensitive_pattern`, `verena_client_ip`.

Constants for wp-config.php: `VERENA_SITE_KEY`, `VERENA_SECRET_KEY`, `VERENA_API_URL` (another Verena server, for testing), `VERENA_DISABLED` (turns the check off).

== External services ==

This plugin uses Verena Presence (https://verena.se), a human verification service run by Verena.

* **Nothing before you connect.** Until the site has Verena keys, the plugin loads nothing from Verena and sends it nothing.
* **The widget.** Pages with a protected form load Verena's script from widget.verena.se. The check itself shows in a frame from verena.se.
* **During the check.** The visitor's browser and phone send Verena what it needs to tell a real device from a bot. This includes device attestation data and the operating system and browser version. Like any web request, it can include the visitor's IP address. Verena does not learn who the visitor is.
* **Checking a submission.** When a protected form is sent, your server sends the one-time token to https://verena.se/v1/verify, with your secret key.
* **Connecting.** "Connect to Verena" sends your site's address and name to Verena. Your server then fetches the new keys from https://verena.se/v1/connect/token.

Terms: https://verena.se/terms

Privacy policy: https://verena.se/privacy

== Installation ==

1. Install and activate the plugin.
2. Go to Settings → Verena and click "Connect to Verena". Sign in with GitHub or GitLab, then confirm.
3. Tick the forms you want to protect.
4. For Contact Form 7 and WPForms, also add the Verena tag or field to your forms.

== Frequently Asked Questions ==

= What about visitors without a smartphone? =

They can't pass the check. Protect the forms where a real person matters most, and leave the others open.

= Does it stop password guessing on the login form? =

On the login form, yes: a login without a human check is refused before WordPress says whether the password was right. It does not cover XML-RPC or application passwords, which have no form to show a check in. Turn XML-RPC off if you don't use it.

= Does it work with the WooCommerce Checkout block? =

Not yet. To protect checkout, use the classic checkout (the `[woocommerce_checkout]` shortcode).

= Can I lock myself out? =

Only if you protect the login form and then can't pass the check yourself: you have no phone at hand, or Verena can't be reached. Then add `define( 'VERENA_DISABLED', true );` to wp-config.php. That turns the check off everywhere until you remove the line.

Otherwise no. A site that isn't connected shows and checks nothing. A secret key that Verena turns down never blocks the login. Instead, an admin notice tells you to fix it.

== Screenshots ==

1. Settings → Verena: connect in one click, then tick the forms to protect.
2. The human check in a WPForms form.
3. The human check in a Contact Form 7 form.

== Changelog ==

= 0.1.1 =
* Saved form drafts leave out more: PINs, bank details, and any card number or IBAN whatever its field is called.
* New setting: a list of field names that drafts never keep.
* No setup notice on the dashboard.

= 0.1.0 =
* First version.
