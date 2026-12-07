# Changelog

## 0.2.0 – 2026-12-07

- EAD 2002: an ordered list is `<list>` without `@type`; apeEAD rejects `type="simple"`. The item numbers stay text as before.
- Transcription mode: new option `withLineSeparator()`, text put before each `<lb/>` and `<pb/>` that does not start its parent. The `lub` and `sgMissiven` presets use `"\n"`, as lub3 and zero did; the default is none.

## 0.1.0 – 2026-12-07

- First release: TEI, EAD 2002 and EAD3 profiles, constructs, transcription mode, presets for Anton, lub3 and sg-missiven.
