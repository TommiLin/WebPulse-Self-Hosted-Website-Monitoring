# Interface languages

WebPulse ships English (en), Russian (ru) and Ukrainian (uk) catalogs.

Each locales/<code>.json contains meta, messages and plurals. English source strings are message keys. Keep placeholders such as {name}, {target}, {count} and {minutes} identical in every translation. Preserve leading and trailing whitespace and embedded newlines used by composed messages.

The metadata defines the language name, native display name, browser locale, direction, date format and numeric separators. Ukrainian and Russian use one, few, many and other plural forms for monitor_count.

Use t() for translated strings, ht() for escaped HTML output and tp() for counted messages. Never interpolate untranslated user data into HTML. Client translations are delivered through the escaped data-i18n payload and WebPulseI18n.t().

Add languages as complete catalogs, check JSON validity and placeholder parity, then verify authentication, organization access, monitor charts, notifications and responsive navigation.

Keep source code, comments and documentation in English. Localized interface text belongs in the JSON catalogs.
