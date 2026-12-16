# Changelog

## 0.3.1 – 2026-12-16

- `<br>` (or an allowed `<lb/>`) at the end of a line and the line break after it are one line break, not two, where a soft break is a line break. Two written ones stay two.

## 0.3.0 – 2026-12-09

- Transcription mode: new option `withJoinMark()`, a line-end mark that always joins the next line (`<lb break="no"/>`), also before «und», «oder» …, where a hyphen stays. The `lub` preset uses `=`, for words like «urkh= / und» (urkhund).

## 0.2.0 – 2026-12-07

- EAD 2002: an ordered list is `<list>` without `@type`; apeEAD rejects `type="simple"`. The item numbers stay text as before.
- Transcription mode: new option `withLineSeparator()`, text put before each `<lb/>` and `<pb/>` that does not start its parent. The `lub` and `sgMissiven` presets use `"\n"`, as lub3 and zero did; the default is none.

## 0.1.0 – 2026-12-07

- First release: TEI, EAD 2002 and EAD3 profiles, constructs, transcription mode, presets for Anton, lub3 and sg-missiven.
