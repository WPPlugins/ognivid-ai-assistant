=== OGNIVID AI Assistant ===
Contributors: diimasogan
Tags: ai, chatbot, lead generation, claude, openai
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI intake assistant that interviews your visitors about their project and emails you a structured project brief (HTML + PDF).

== Description ==

OGNIVID AI Assistant adds a chat button to your site. When a visitor opens it, an AI assistant interviews them like an experienced consultant: what they need, which systems are involved, constraints, urgency, timeline, budget and contact details. It then shows the visitor a short summary, and only after they confirm does it send you a structured **Project Brief**.

You receive the brief as an HTML email with a PDF attached, the customer receives a copy, and every brief is stored in a private **AI Briefs** inbox in wp-admin.

**Highlights**

* **Consultative interview**: short replies, one or two focused questions at a time, then a summary the visitor confirms.
* **Structured brief**: customer details, summary, problem, goals, current systems, requirements, constraints, urgency, timeline, budget, relevant services, an initial recommendation and open questions.
* **Email + PDF** for you and a copy for the customer (with an optional WhatsApp follow-up link).
* **AI Briefs inbox** in wp-admin: customer, urgency, source and status columns, unread badge, status filter, full transcript, PDF download, internal notes, one-click reply by email or WhatsApp.
* **Your business, your words**: business name, description, services, extra instructions and greeting are all set in the settings, so the assistant talks about *your* business.
* **9 AI providers**: Anthropic Claude (default), OpenAI, Google Gemini, Mistral, DeepSeek, xAI, Groq, OpenRouter, or any OpenAI-compatible endpoint.
* **WordPress AI (7.0+)**: use the AI connection you already set up in WordPress (Settings → Connectors). No separate API key needed.
* **Embed anywhere**: floating chat button, or place the chat inside a page with the **OGNIVID AI Assistant** block or the `[ognivid_ai_assistant]` shortcode.
* **Webhook**: send every new brief as JSON to Zapier, Make, n8n or your own endpoint, with an optional HMAC signature.
* **Privacy tools**: optional consent checkbox, automatic deletion after a number of days, and support for Tools → Export / Erase Personal Data.
* **Spam protection**: optional Cloudflare Turnstile check, on top of the built-in limits and honeypot.
* **Developer hooks**: `ognivid_ai_brief_created`, `ognivid_ai_brief`, `ognivid_ai_system_prompt`, `ognivid_ai_webhook_payload`, `ognivid_ai_widget_visible` and more.
* **Never loses a lead**: if no AI provider is configured, the provider fails, credit runs out or the daily limit is reached, visitors get a short form instead and you still receive the brief.
* **Bilingual widget**: English and Indonesian, following the page language.
* **Safeguards**: conversation history kept on the server, same-origin check, per-conversation, per-visitor and daily limits, honeypot on the form, test mode, and private PDF storage.

**OGNIVID AI Assistant Pro** is an optional paid add-on (sold at [assets.ognivid.com](https://assets.ognivid.com/downloads/ognivid-ai-assistant-pro/)) with Telegram/Slack/Discord notifications, Google Sheets, a booking link after the brief, a conversion dashboard, lead scoring, CSV export, white-label emails and PDFs, industry interview templates and more. Everything in this plugin works without it.

The plugin was built for [ognivid.com](https://ognivid.com/) and is free and open source. Source code, documentation and a live mockup: [github.com/diimasogan/ognivid-ai-assistant](https://github.com/diimasogan/ognivid-ai-assistant).

== External services ==

This plugin can connect to **one** third-party AI service that you choose in **Settings → OGNIVID AI Assistant**. Nothing is sent to any AI service until you select a provider **and** enter your own API key. With the provider set to "Off" (or no API key), the plugin only uses the built-in form and makes no external requests.

**What is sent and when:** each time a visitor sends a chat message, the plugin sends the conversation so far (the visitor's messages and the assistant's replies), the system instructions built from your settings (business name, description, services, extra instructions) and the page language to the selected provider's API, so it can generate the next reply. Contact details are sent only if the visitor types them into the chat. No data is sent on page load, and nothing is sent for visitors who never open the chat.

The provider you choose processes this data under its own terms:

* **Anthropic (Claude)**, api.anthropic.com. [Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy policy](https://www.anthropic.com/legal/privacy)
* **OpenAI**, api.openai.com. [Terms](https://openai.com/policies/services-agreement/), [Privacy policy](https://openai.com/policies/privacy-policy/)
* **Google Gemini**, generativelanguage.googleapis.com. [Terms](https://ai.google.dev/gemini-api/terms), [Privacy policy](https://policies.google.com/privacy)
* **Mistral AI**, api.mistral.ai. [Terms and privacy](https://mistral.ai/terms)
* **DeepSeek**, api.deepseek.com. [Terms](https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html), [Privacy policy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)
* **xAI (Grok)**, api.x.ai. [Terms](https://x.ai/legal/terms-of-service), [Privacy policy](https://x.ai/legal/privacy-policy)
* **Groq**, api.groq.com. [Terms](https://groq.com/terms-of-use), [Privacy policy](https://groq.com/privacy-policy)
* **OpenRouter**, openrouter.ai. [Terms](https://openrouter.ai/terms), [Privacy policy](https://openrouter.ai/privacy)
* **Custom endpoint**: any OpenAI-compatible URL you enter yourself; that service's own terms apply.

With the provider set to **WordPress AI**, the plugin sends the same data through the WordPress AI Client to the AI service connected in Settings → Connectors (WordPress 7.0+); that service's terms apply.

**Webhook (optional).** If you enter a webhook URL in the settings, each new brief (customer details, brief fields, reference and the conversation transcript) is sent as JSON to that URL when it is created. Nothing is sent while the field is empty. The service you choose (for example Zapier, Make or n8n) processes the data under its own terms.

**Cloudflare Turnstile (optional).** If you enter a Turnstile site key and secret key, the widget loads Cloudflare's Turnstile script (challenges.cloudflare.com) after the visitor opens or interacts with the chat, and the server verifies the resulting token with Cloudflare when a new conversation starts or the form is sent. Cloudflare receives the usual browser information needed for the check and the visitor's IP address. Nothing is loaded while the keys are empty. [Turnstile terms](https://www.cloudflare.com/website-terms/), [Privacy policy](https://www.cloudflare.com/privacypolicy/)

Briefs are delivered with WordPress's own `wp_mail()` function, through whatever mail setup your site uses.

== Installation ==

1. Install the plugin from **Plugins → Add New Plugin** (search for "OGNIVID AI Assistant"), or upload the ZIP via **Plugins → Add New Plugin → Upload Plugin**.
2. Activate the plugin. A new **AI Briefs** menu appears.
3. Go to **Settings → OGNIVID AI Assistant**. The plugin starts in **test mode**, so only logged-in administrators see the chat button.
4. Fill in **Your business** (name, description, services). This is what the assistant knows about you.
5. Choose an **AI provider**, paste your API key and enter a model ID. Leave the key empty to use the form only.
6. Set **Send briefs to**, make sure your site can send email (for example with an SMTP plugin), and send a test brief.
7. Untick **Test mode** and save. The assistant is now live.

== Frequently Asked Questions ==

= Do I need an AI subscription? =

You need an API key from the provider you choose. API usage is billed by the provider (for example Anthropic or OpenAI) and is separate from consumer subscriptions such as ChatGPT Plus or Claude Pro. Without a key, the plugin works in form-only mode for free.

= Which provider should I use? =

Anthropic Claude is the default and the provider the plugin was designed around. You can switch to OpenAI, Gemini, Mistral, DeepSeek, xAI, Groq, OpenRouter or a custom endpoint at any time.

= Where are briefs stored? =

In your own WordPress database as a private post type (wp-admin → AI Briefs). PDFs are written to a protected folder inside uploads and can only be downloaded by logged-in users who can edit the brief.

= What happens when the AI is unavailable? =

The chat switches to a short form automatically. You still receive the brief by email and in AI Briefs.

= Can visitors abuse it? =

Requests must come from your own site, and you can limit messages per conversation, characters per message, messages per visitor per hour and AI conversations per day.

= Can I put the chat inside a page instead of the floating button? =

Yes. Add the **OGNIVID AI Assistant** block, or the shortcode `[ognivid_ai_assistant]`, to any page. On that page the floating button is hidden.

= How do I send briefs to Google Sheets, a CRM or Slack? =

Enter a webhook URL (for example from Zapier, Make or n8n) under Settings → OGNIVID AI Assistant → Integrations and click "Send a test brief". Every new brief is posted to that URL as JSON.

= How do I handle data requests and deletion? =

Briefs appear in Tools → Export Personal Data and Tools → Erase Personal Data (by the customer's email address). You can also set "Keep briefs for" a number of days so old briefs and their PDFs are deleted automatically, and require a consent checkbox before visitors can chat.

= Is it translated? =

The chat widget is in English and Indonesian and follows the page language. The admin screens are in English.

== Screenshots ==

1. The chat widget interviewing a visitor.
2. The project brief email the team receives.
3. The AI Briefs inbox in wp-admin.
4. The settings page: business profile and AI provider.

== Changelog ==

= 2.2.0 =
* New: buttons after a brief is sent (used by add-ons, for example a booking link).
* New: developer hooks `ognivid_ai_branding`, `ognivid_ai_done_actions`, `ognivid_ai_chat_started` and `ognivid_ai_widget_config`.
* New: "Settings" link on the Plugins screen, and information about the optional Pro add-on.

= 2.1.0 =
* New: "WordPress AI" provider that uses the WordPress AI Client (WordPress 7.0+), with no separate API key.
* New: OGNIVID AI Assistant block and `[ognivid_ai_assistant]` shortcode to embed the chat in a page.
* New: webhook for new briefs (Zapier, Make, n8n…) with optional HMAC signature and a test button.
* New: privacy tools: consent checkbox, automatic deletion after N days, personal data exporter and eraser, suggested privacy policy text.
* New: optional Cloudflare Turnstile spam check.
* New: developer hooks (`ognivid_ai_brief_created`, `ognivid_ai_brief`, `ognivid_ai_system_prompt`, `ognivid_ai_webhook_payload`, `ognivid_ai_widget_visible`, `ognivid_ai_settings_sections`, `ognivid_ai_sanitize_settings`).
* Fix: the service list in the fallback form now uses the services from your settings.
* Fix: a brief's PDF is deleted together with the brief.

= 2.0.0 =
* Business profile settings (name, description, services, extra instructions, greeting) so the plugin works for any business.
* Accent colour setting.
* Unique `ognivid_ai_` prefix for all options, post types and meta (existing 1.x data is migrated automatically).
* `uninstall.php` removes plugin options.
* Built-in PDF writer (no third-party library).
* Defaults use the site name and admin email.

= 1.2.0 =
* New providers: OpenAI, Mistral, DeepSeek and xAI.

= 1.1.0 =
* AI Briefs inbox: status, unread badge, filters, internal notes and reply buttons.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 2.2.0 =
Adds hooks for add-ons and post-brief buttons. No changes to your settings or briefs.

= 2.1.0 =
Adds WordPress AI support, an embeddable block/shortcode, webhook, privacy tools and Turnstile. Existing settings and briefs are kept.

= 2.0.0 =
Adds business profile settings. Existing settings and briefs are migrated automatically.
