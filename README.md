# Option Source, for Craft

Option Source adds four dynamic field types to Craft CMS: Dropdown, Radio Buttons, Checkboxes and Multi-select. They work like Craft's own fields, with one difference. The options are not typed into a table. They come from a Twig snippet in the field's settings, so the list can follow your entries, categories, globals or anything else Twig can reach.

The plugin stores nothing of its own, makes no call to an outside server and collects no data.

## Requirements

- Craft CMS 5.0 or later
- PHP 8.2 or later

## Install

From the Plugin Store, search for "Option Source", or from a terminal in your Craft project:

```
composer require urgesta/craft-option-source
php craft plugin/install urgesta-option-source
```

Installing creates no tables.

## Use

1. In Settings, Fields, add a field and pick one of the four types ending in "(Twig)".
2. Write a Twig snippet that prints the options.
3. Add the field to a layout as usual.

The values are saved the way Craft's own option fields save them, so in your templates `entry.colour.value`, `entry.colour.label` and `entry.colour.options` work as they do for a normal Dropdown. Multi-select and Checkboxes give a list you can loop over.

## What the snippet prints

Either JSON or plain lines. Pick whichever is easier to write.

A list of labels and values, built from entries:

```twig
{% set rows = [] %}
{% for entry in craft.entries.section('products').orderBy('title').all() %}
  {% set rows = rows|merge([{label: entry.title, value: entry.id}]) %}
{% endfor %}
{{ rows|json_encode|raw }}
```

One option per line, written `Label | value`. A line with no bar uses the text as both label and value:

```twig
{% for cat in craft.categories.group('topics').all() %}
{{ cat.title }} | {{ cat.slug }}
{% endfor %}
```

Other JSON shapes that work:

- A list of plain strings: `["Small", "Medium", "Large"]`
- An object of value to label: `{"no": "Norway", "se": "Sweden"}`

Rules the plugin applies:

- Spaces around labels and values are trimmed.
- If two options share a value, the first one is kept.
- An option with no label uses its value as the label.
- A list can hold up to 5,000 options. A longer list is treated as an error.

## When the snippet runs

The snippet runs once a request and the answer is kept, however many times the field is shown or read. The same snippet used in two fields also runs once.

If your options depend on the entry being edited, switch on "The options depend on the entry". The snippet then gets an `element` variable and runs once for each entry. The snippet always gets a `field` variable.

The snippet runs in your site templates mode, so your own Twig functions, macros and variables are available. Only users who can change field settings (admins) can write it.

## Preview and default value

On the field's settings page, "Preview the options" runs the snippet as it stands in the box, without saving, and lists the first 50 options it returns, or the error. Only admins can run it.

"Default value" takes the values to select on a new entry, one per line. Values that are not in the list are ignored. Craft's "Default?" column from its own option fields is replaced by this box.

## GraphQL

Reading the field gives the saved value (a list of values for Checkboxes and Multi-select), as for Craft's own option fields. In mutations the argument's description lists the values the snippet returns right now, and a value outside the list is refused, unless the entry already held it.

## When a saved value is no longer in the list

If an entry holds a value that the snippet no longer prints, the value is not thrown away.

- In the control panel it still shows in the field, as "value (no longer in the list)", and stays selected. Saving the entry keeps it. Untick or pick another option to change it.
- In your templates the value is still on the field. Its `valid` property is `false` and its `label` is empty, which is how Craft marks a value that is not among the options. Check `entry.colour.valid` if you want to hide such values on the front end.

## When the snippet fails

A Twig error, a bad function name or output that is not a list of options never breaks the entry page.

- Admins see a short red message in the field with the error text.
- Everyone else sees an empty field with no message.
- The saved values are posted back unchanged, so saving an entry while the snippet is broken does not lose anything.
- Templates get an empty list of options.

A snippet with a syntax error is refused when you save the field's settings.

## Limits

- Option groups, icons and colours are not supported.
- The snippet is checked for syntax when you save it, but its output is only seen when a field is shown or previewed.
