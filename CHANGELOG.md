# Release Notes for Option Source, for Craft

## 1.0.1 - 2026-12-25

### Changed
- Package description, keywords and the first line of the README now say "dynamic" dropdown, the words people search for. No code changed.

## 1.0.0 - 2026-12-24

### Added
- Initial release.
- Four field types: Dropdown, Radio Buttons, Checkboxes and Multi-select, with options from a Twig snippet in the field settings.
- The snippet prints JSON or `Label | value` lines.
- The snippet runs once a request and the answer is kept. An optional switch gives it the entry being edited.
- A saved value that has left the list stays selected and is marked "no longer in the list". Saving keeps it.
- A settings preview that runs the snippet without saving, and a default value box.
- GraphQL: values read as for Craft's own option fields, and mutation arguments and input schema list the current options.
- Checkbox and multi-select lists keep a saved value that has left the list when the entry is saved (Craft drops such values on its own).
- A failing snippet shows its error to admins only. Authors see an empty field and their saved values are kept.
