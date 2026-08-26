# Privacy

AI Post Editor Chat has no analytics, telemetry, advertisements, or remotely loaded JavaScript. It does not sell data.

When an editor sends a request, WordPress transfers the current unsaved title, complete serialized block content, optional selected-block details, the editor's prompt, and the configured number of recent visible chat messages to the selected OpenAI or Anthropic API. Configured failover may transfer the same request to the secondary provider after a transient failure. No request is sent until the editor accepts the current data-transfer notice when acknowledgement is enabled.

If an administrator enables image generation, an image request transfers the editor's image prompt and selected post text to the configured OpenAI image model. If no text is selected, it transfers the complete post body instead. The returned image is stored as a WordPress Media Library attachment immediately and then inserted into the unsaved editor state. Image generation is never enabled by default.

API keys remain server-side. Database-stored keys use authenticated encryption; `wp-config.php` constants are preferred. The plugin stores visible prompts, replies, proposal summaries, provider/model identifiers, status, and optional token counts according to the configured retention period. It does not store submitted post snapshots in its chat tables or logs.

Site administrators are responsible for selecting providers, configuring privacy-policy links, defining retention, obtaining any additional legal basis or consent their jurisdiction requires, and honoring deletion/export requests. Provider processing is governed by the administrator's contracts and the providers' current policies.

Deleting a thread removes its messages. Administrators can delete all chat history in settings. Full plugin data is removed on uninstall only when **Delete all plugin data on uninstall** is enabled before uninstalling.
