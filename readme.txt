=== BounceLayer Email Verification – Block Fake, Disposable & Mistyped Emails ===
Contributors: bouncelayer
Tags: email verification, email validation, disposable email, fake email, woocommerce
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stop fake, throwaway and mistyped email addresses in your forms and WooCommerce checkout. Real visitors are never blocked when the service is slow.

== Description ==

**BounceLayer Email Verification** checks every email address entered in your WordPress forms and WooCommerce checkout in real time, and stops fake, disposable (temporary) and mistyped addresses before they reach your users, orders or mailing list.

Bad email addresses cost you money: orders whose receipts never arrive, fake accounts, spam signups, bounced newsletters and a damaged sender reputation. BounceLayer validates each address at the moment it is typed into a form, with a real mailbox check, not just a format check.

= Why site owners choose BounceLayer =

* **Real email verification, not just a regex.** Syntax, domain and MX records, disposable-domain detection (100,000+ throwaway domains) and a live mailbox (SMTP) check.
* **Typos get a fix.** "jane@gmial.com" is stopped with "Did you mean jane@gmail.com?", so you keep the customer instead of losing them.
* **Blocks disposable and temporary email.** Stop 10-minute-mail and burner inboxes from abusing free trials, coupons and signups.
* **Never blocks a real customer because of us.** If an address can't be confirmed, or BounceLayer is slow or unreachable, the form goes through. You set the maximum wait (5 seconds by default).
* **WooCommerce ready.** Works with both the classic and the new block checkout.
* **You stay in control.** Choose what to block (invalid, disposable, typos, role addresses, catch-all, free providers), keep allow and block lists, and write your own messages.
* **Light and private.** No scripts or styles on your public pages, no tracking, and only the email address being checked is ever sent.
* **Free to start.** 300 free verifications every month, no credit card.

= Forms it protects =

* WordPress registration (including multisite signup) and profile email changes
* Comments (off by default)
* WooCommerce checkout (classic and block checkout), My Account registration and account email changes
* Contact Form 7
* WPForms (Lite and Pro)
* Gravity Forms
* Elementor Pro forms

Each one can be switched on or off. Developers can check any address with `bouncelayer_check_email( $email, $context )` and adjust behaviour with the `bouncelayer_should_check`, `bouncelayer_decision` and `bouncelayer_message` filters.

= What it costs =

The plugin is free. Checks use credits from your BounceLayer account: 1 credit per address. Results that can't be confirmed are free, and the same address is not checked again for an hour. New accounts get 300 free credits every month, no card needed. Paid plans start at $12 a month for 5,000 checks.

To stop bots from spending your credits, each visitor IP can trigger at most 20 checks per 10 minutes (you can change this). Logged-in administrators are not checked.

= External services =

This plugin connects to the BounceLayer email verification API (https://api.bouncelayer.com), run by BounceLayer. It is needed to check whether an email address is real.

* **When:** each time a visitor submits a form you have chosen to protect, when you use "Test an address" on the settings page, and when you save your API key or open the settings page (to show your credit balance).
* **What is sent:** the email address being checked, your API key, and the plugin and WordPress version numbers. Nothing else from the form, the visitor or your site is sent. Visitor IP addresses are not sent.
* **Service links:** [Terms of service](https://bouncelayer.com/terms) and [Privacy policy](https://bouncelayer.com/privacy).

No data is sent until you connect an API key.

== Installation ==

1. Install and activate the plugin from Plugins > Add New.
2. Create a free BounceLayer account at https://bouncelayer.com/sign-up and copy an API key from the dashboard.
3. Go to Settings > BounceLayer, paste the key and click Connect.
4. Use "Test an address" to see what a visitor would see, then choose which forms to protect.

The full setup guide is at https://bouncelayer.com/integrations/wordpress

== Frequently Asked Questions ==

= Will it slow down my forms? =

Only protected forms are checked, only when submitted, and only once per address per hour. Most checks take well under a second. If BounceLayer takes longer than your limit (5 seconds by default), the form goes through.

= What happens if BounceLayer is down or I run out of credits? =

Your forms keep working. Addresses are let through unchecked and you see a notice in wp-admin. Nothing is ever blocked because of a service problem.

= Can it block a real customer? =

Addresses that can't be confirmed (for example at companies whose mail servers hide whether a mailbox exists) are always allowed. Catch-all and role addresses (info@, sales@) are allowed by default. If you ever need to, add a domain or address to "Always allow".

= Does it work with my form plugin? =

It works with the forms listed above. For anything else, a developer can call `bouncelayer_check_email()` from the form's own validation hook.

= Is it GDPR friendly? =

Only the email address is sent, and only when a protected form is submitted. BounceLayer doesn't receive names, IP addresses or other form fields. See the privacy policy for how long results are kept.

= Where do I get help? =

Read the full guide at https://bouncelayer.com/integrations/wordpress, use the plugin's support forum on WordPress.org, or email support@bouncelayer.com.

== Screenshots ==

1. Connect in 30 seconds: paste your API key, see your credits and test any address.
2. Choose which forms to protect and which results to block, with your own allow and block lists.
3. A mistyped address on the registration form gets a "Did you mean…?" fix.
4. A disposable address stopped at WooCommerce block checkout.

== Changelog ==

= 1.0.0 =
* First release: WordPress registration, comments and profile, WooCommerce classic and block checkout, Contact Form 7, WPForms, Gravity Forms and Elementor Pro forms.

== Upgrade Notice ==

= 1.0.0 =
First release.
