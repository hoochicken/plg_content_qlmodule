# plg_content_qlmodule

Content plugin that loads any published site module into an article (or any text that runs through
"prepare content", e.g. a custom module) – without assigning the module to a menu item or a position.
Module parameters can be overridden per tag, so one module can serve many places.

## Usage

```
{qlmodule qlmoduleId="12" /}
```

renders module 12 at that place. A tag standing alone in a paragraph (`<p>{qlmodule … /}</p>`) replaces
the whole paragraph, so the module's `<div>` does not end up inside a `<p>`.

### Override module parameters

Every attribute except `qlmoduleId` overrides the module parameter of the same name:

```
{qlmodule qlmoduleId="12" display_type="category" category="7" /}
```

Example: one mod_qlcontact module as a "template", shown with a different category in each article.

- `~~` in a value becomes a line break
- `JSON[...]` / `JSON{...}` become an array / object, single quotes are allowed:
  `{qlmodule qlmoduleId="5" list="JSON['a','b']" /}`
- Values may contain `}`, e.g. JSON for mod_qlcode's parameters:
  `{qlmodule qlmoduleId="5" codeParams="{'numContactId':'13','strClass':'one_third'}" /}`
  (available as `$codeParams` in the mod_qlcode PHP code)
- Parameter names: see the module's manifest XML (`<field name="…">`)

### Which modules are shown

The module must be a **published site module** whose module type is enabled, within its publishing dates,
with an **access level** the visitor has and – on multilingual sites – the current language or "All".
The menu assignment is ignored. mod_qlmodule is never rendered. A module that would load itself
(directly or via other modules) is not rendered again; nesting is limited to 5 levels.

If a tag cannot be rendered it is removed silently; users who may manage modules get a warning message
with the reason. In the search index and in the API the tags are removed.

## Requirements

Joomla 6, PHP 8.3+

## Development

```sh
composer install
vendor/bin/phpunit            # needs a Joomla installation: the surrounding site or JOOMLA_ROOT=/path/to/joomla
vendor/bin/php-cs-fixer fix
vendor/bin/rector --dry-run
```

## What about a coffee ..

I love coding. My extensions are for free. Wanna say thanks? You're welcome!
<https://www.buymeacoffee.com/mareikeRiegel>
