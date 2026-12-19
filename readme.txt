=== WooCommerce AI Store Copilot ===
Contributors: zayaan
Tags: woocommerce, ai, copilot, catalog, seo, reviews
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-powered catalog optimization, search insights, review management, and store analytics for WooCommerce with human-in-the-loop approval and 30-day undo.

== Description ==

WooCommerce AI Store Copilot helps you manage your store by automating catalog improvements, analyzing zero-result searches, drafting review replies, and providing daily business briefings. All AI-generated changes go through an approval queue, and every change can be undone within 30 days.

= Key Features =

* **Catalog Optimizer**: Scans products for missing SEO meta, descriptions, alt text, and FAQs. Generates AI proposals for review.
* **Approval Queue**: Human-in-the-loop workflow. Approve or reject AI suggestions with side-by-side diffs.
* **30-Day Undo**: Every applied change creates a snapshot. Roll back anytime within 30 days.
* **Zero-Result Search Insights**: Tracks what customers are searching for but not finding. Get AI suggestions for tags and synonyms.
* **Review Management**: Draft professional replies to customer reviews using your brand voice.
* **Daily Briefing**: Aggregate store metrics and AI-generated priorities delivered daily.
* **Auto-Pilot**: Optional automated background tasks for catalog backfill, briefing, and search analysis.
* **Router Provider**: Connect any OpenAI-compatible endpoint (OpenRouter, Together, Groq, Mistral, Ollama, custom). Presets auto-fill the base URL; pricing is optional — calls still work with cost recorded as "unknown".
* **AI MCP Integration**: Optional integration with AI MCP for shared key routing and centralized provider management.

= Privacy & Security =

* No customer PII is sent to external AI providers. Only anonymized product data and aggregate metrics are used.
* API keys are encrypted at rest using AES-256-GCM.
* All AI prompts are scrubbed of personal data before sending.
* Direct access to PHP files is blocked.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/woo-ai-copilot`, or install via WordPress plugins screen.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Go to WooCommerce → AI Copilot to configure your AI provider and settings.
4. Choose a provider: OpenAI, Anthropic, Gemini, or Router (OpenRouter / Together / Groq / Mistral / Ollama / custom OpenAI-compatible endpoint).
5. Enter your API key (encrypted with AES-256-GCM). Router keys are optional for local endpoints like Ollama.
6. Start a catalog scan or enable Auto-Pilot.

== Frequently Asked Questions ==

= Which AI providers are supported? =

OpenAI, Anthropic Claude, Google Gemini, and a flexible Router that works with any OpenAI-compatible endpoint (OpenRouter, Together, Groq, Mistral, Ollama, or any custom base URL). You can also use AI MCP if installed.

= Is my data safe? =

Yes. No customer names, emails, or addresses are sent to AI providers. Only product copy, SKUs, and aggregate metrics are used.

= Can I undo changes? =

Yes. Every change is snapshotted. You can roll back any change within 30 days from the Undo tab.

= Does the Router require pricing? =

No. Router pricing is optional. If you leave it blank, calls still work; cost is recorded as "unknown" and daily/monthly budgets cannot block unpriced calls.

== Changelog ==

= 1.0.0 =
* Initial release.
* Catalog optimization and approval queue.
* Zero-result search tracking.
* Review reply drafting.
* Daily briefing and Auto-Pilot.
* Router provider with presets for OpenRouter, Together, Groq, Mistral, Ollama, and custom OpenAI-compatible endpoints.
* AI MCP integration bridge.
* Premium admin UI built with React, TypeScript, Tailwind CSS, and shadcn-style primitives.
