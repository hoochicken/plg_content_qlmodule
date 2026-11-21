# plg_content_qlmodule – notes for Claude

Content plugin: `{qlmodule qlmoduleId="12" someParam="value" /}` renders site module 12 inside the text,
attributes override the module's params. User documentation: `README.md`.

## Structure

- Joomla 6 plugin: `services/provider.php` (injects the database), namespace `Hoochicken\Plugin\Content\Qlmodule`.
- `src/Extension/Qlmodule.php`: subscriber for `onContentPrepare`.
  - strips the tags for `com_finder.indexer` and the API client
  - `render()`: id check → recursion guard (`$stack` of ids being rendered, `MAX_DEPTH` 5) →
    `ModuleRepository::findVisible()` → merge tag attributes into the module params (Registry) →
    `HtmlDocument::loadRenderer('module')->render($module, ['style' => 'none'])`
  - problems are only enqueued as messages for users with `core.manage` on `com_modules`
  - `setRepository()` exists for tests
- `src/Helper/TagParser.php`: pure PHP. Tag regex (attributes may contain `}`, quotes may be `&quot;`),
  `<p>TAG</p>` is replaced as a whole, value parsing (`~~` → newline, `JSON…` prefix → decoded).
- `src/Helper/ModuleRepository.php`: one query mirroring `ModuleHelper::getModuleList()` minus the menu
  assignment: published, `client_id = 0`, extension enabled, access in the user's view levels,
  publish_up/down (UTC, `gmdate`), language filter on multilingual sites. Adds `name`, `style`,
  `position`, `menuid` like Joomla does. Not `final` because it is mocked.
- Language files without tag prefix, en-GB and de-DE with the same keys; no media, no options.

## Tests

```sh
docker.exe exec -e XDEBUG_MODE=off -w /var/www/html/plugins/content/qlmodule webserver vendor/bin/phpunit
docker.exe exec -e XDEBUG_MODE=off -w /var/www/html/plugins/content/qlmodule webserver vendor/bin/php-cs-fixer fix --dry-run --diff
```

- `Helper/TagParserTest`: tag variants, paragraphs, JSON values with braces, attribute parsing.
- `Helper/ModuleRepositoryTest`: asserts the generated SQL and the bound values (`getBounded()`).
- `Extension/QlmoduleTest`: mocked app/user/document; the stubbed module renderer runs the plugin again on
  the module content to test nesting and the recursion guard.
- `Package/PackageTest`: manifest ↔ files, version = `_jupdate` (Joomla `6\..*`), language keys used in
  manifest and code, PHP lint.

## Behaviour changes in 2.0.0 (vs. 1.x)

Respecting access level / language / enabled extension / `client_id` is new (1.x rendered any module, even
Special-access or administrator modules, to everybody). Error messages are no longer shown to visitors.
`Factory::getDate()` is not used on purpose (needs the DB service; breaks unit tests).
