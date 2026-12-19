# Changelog

## 1.0.0 - 2026-12-20

### Added
- Initial release of WooCommerce AI Store Copilot.
- Modular monolith architecture with DI container.
- AI provider support for OpenAI, Anthropic, Google Gemini, and a flexible **Router** for any OpenAI-compatible endpoint (OpenRouter, Together, Groq, Mistral, Ollama, custom).
- Router presets auto-fill the base URL; pricing is optional — blank pricing means calls still work, cost is recorded as `unknown`.
- CostGuard budget and call cap enforcement.
- Approval queue with atomic claim and stale-hash conflict detection.
- 30-day undo snapshots with rollback capability.
- Catalog scanner and optimizer for SEO, descriptions, alt text, and FAQs.
- Zero-result search tracking and AI-driven fix suggestions.
- Review digest generation and reply drafting.
- Daily briefing with local metrics and optional AI narrative.
- Auto-Pilot scheduler with guardrails and exclusion rules.
- Admin REST API (`wac-admin/v1`) with permission checks.
- Premium admin UI built with React, TypeScript, Tailwind CSS, and shadcn-style primitives (WCAG 2.1 AA).
- AI MCP integration bridge (optional, read-only).
- System health check endpoint.
- Encryption for API keys (AES-256-GCM).
- Privacy scrubber for all AI prompts.
- Full translation template (`languages/woo-ai-copilot.pot`) with custom extractor (`bin/make-pot.php`).
