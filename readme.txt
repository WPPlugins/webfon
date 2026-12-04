=== Webfon ===
Contributors: cesurapp
Tags: web phone, click to call, voice call, video call, live chat
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visitors call you from your site by voice or video with one click, write in live chat or ask the AI agent.

== Description ==

Add Webfon to every page of your WordPress site. Visitors call your team by voice or video without installing an app or dialing a number. Those who prefer to write use live chat. Your team answers calls and messages in the Webfon Panel or the mobile app.

The plugin is free and needs a Webfon account (https://webfon.io). The widget's look, working hours and channels are set in the Webfon panel.

Optionally, users signed in to your site (WooCommerce customers included) call and chat as themselves: your team sees who they are, and their conversations follow them to every device they sign in on.

On a WooCommerce store, Webfon's AI agent can also find your products for any visitor, answer a signed-in customer about their own orders, downloads and coupons, and on their request cancel an order awaiting payment, add their note to an order, email them an order's details or sign them up for a back-in-stock email. You tick which of these tools it gets.

== Installation ==

1. Install and activate the plugin.
2. Under Settings → Webfon (on a WooCommerce store, after ticking the AI agent tools to send), click Connect with Webfon. The Webfon panel opens: choose your provider there (its AI agent takes the ticked tools) and go back to the site, which fills in the settings.
3. Or paste the connection code the panel shows under Have a connection code?, or each value into its own field under Advanced.

== External services ==

The plugin uses the Webfon service (https://webfon.io) to offer voice calls, video calls and live chat on your site.

* On every page of the site it loads the widget from https://assets.webfon.io/sdk.js. When a visitor opens the widget (on Webfon's Enterprise plan with Engage on, already after their first click on the page) it connects to Webfon's servers and sends what the conversation needs: messages, files, call audio and video, the address of the page, the browser's language and the device type. Webfon also sees the visitor's IP address.
* The Connect with Webfon and Reconnect buttons open the Webfon panel (https://panel.webfon.io) with your site's address, the address of the plugin's settings page and, on a WooCommerce store, the AI agent tools you ticked: their descriptions and this site's addresses for them. The panel adds those tools to the chosen provider's AI agent and sends the provider's settings back to that page.
* Each time you open Settings → Webfon, the plugin asks the Webfon API (api.webfon.io, or the API URL set there) whether the connection is still current: it sends the provider ID and the SHA-256 hashes of the secret key and the signing secret, never the keys themselves.
* If an API URL is set under Settings → Webfon, the widget connects to that address instead of api.webfon.io.
* Only when a secret key is set: for a user signed in to your site, the plugin signs their user ID, display name, email address, avatar address, language and WooCommerce billing phone into a token, which the widget sends to Webfon when it connects.
* Only when a secret key is set, the site shows avatars (Settings → Discussion → Show Avatars) and you tick Send signed-in users' Gravatar photos under Settings → Webfon (off by default): to send a signed-in user's avatar address only when they have one, the plugin asks Gravatar (https://gravatar.com, by Automattic) once a day whether that address exists. The request carries the hash of the user's email address that WordPress puts in every Gravatar address. A site whose avatars come from a local-avatar plugin sends no such request. Gravatar terms of service: https://wordpress.com/tos/ · privacy policy: https://automattic.com/privacy/
* Only on a WooCommerce store, for the AI agent tools you ticked: the agent calls WooCommerce's public product addresses (its Store API, wc/store/v1/products) for product search and details, and the plugin's addresses (webfon/v1/customers/) for a customer signed in this way who chats with it (never for an account that can edit posts: administrators, editors, shop managers), each of those calls signed with the signing secret set under Settings → Webfon. The plugin answers with that customer's own data: their name, email address, phone and saved addresses; their orders with items, totals, addresses, payment link, refunds and the store's notes to them; their downloads; the coupons meant for them. Webfon gives these answers to the AI model of your agent, at the AI provider whose key you entered in the Webfon panel.

Webfon terms of service: https://webfon.io/legal/terms
Webfon privacy policy: https://webfon.io/legal/privacy

== Frequently Asked Questions ==

= Where do I change the widget's color or position? =

In the Webfon panel. The plugin only puts the widget on your pages.

= Can I hide the widget on some pages? =

Yes: list their addresses under Settings → Webfon → Hide on pages, one per line. * matches anything, so /checkout* hides the checkout and the order confirmation.

= How does the AI agent reach my customers' orders? =

Tick its tools under Settings → Webfon and Reconnect while your provider has an AI agent in the Webfon panel: the panel adds the ticked tools to the agent and sends its signing secret back here. The agent then asks the plugin for the signed-in customer it chats with alone; a call without the secret's signature is refused, and an unticked tool's address answers no call.

== Changelog ==

= 1.0.1 =
* The plugin's icon in the plugin directory.

= 1.0.0 =
* First release.
