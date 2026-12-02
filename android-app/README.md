# Li Rocha Cleaning Services | Native Android client app

A laboratory build for customers of Li Rocha Cleaning Services. It uses native Kotlin and Jetpack Compose, the SYNMERON visual palette, and a local Room catalog. Li Rocha remains the customer-facing brand. No WebView, external navigation, sign-in, or live submissions.

Select a service and a city, review the choices, and save a local draft. Selections survive rotation; an explicitly saved draft is stored on the device. The app states that nothing was sent. Existing optional notifications are local only.

See [Issue #12](https://github.com/PrintiumStudio/lirocha-cleaning-services/issues/12), [build instructions](docs/BUILD.md) and [verified evidence](docs/HOMOLOGATION-REPORT.md). GitHub Actions runs lint, unit and API 35 emulator tests and gates test artifacts. No merge, deploy or Play Store release is part of this block.
