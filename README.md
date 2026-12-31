# ModuleCallControl

A live switchboard for the MikoPBX admin panel. It shows every current call as two people joined by a line, and lets an administrator:

- **Listen**: your phone rings, you pick up and hear both sides. Nobody hears you.
- **Join**: the same, but both sides hear you. You can switch between the two without hanging up.
- **Transfer**: choose who moves and where to, or drag a person from a call onto a phone, queue, menu or conference. The other person is disconnected.

Needs MikoPBX 2026.1.223 or newer.

**Beta:** tested with a simulated Asterisk only, not yet on a real PBX. Try it on a test system first.

## Install

1. In MikoPBX, open **Modules** and upload the `ModuleCallControl-….zip` file from the [releases page](https://github.com/royhoshen2023/ModuleCallControl/releases). Do not use GitHub's "Source code" archives: MikoPBX cannot install them.
2. Switch the module on.
3. Open **Call Control** in the menu and choose your extension under **My phone**. The browser remembers it.

To stop listening, or to leave a call, hang up your phone.

## Good to know

- The people on the call get no signal that somebody listens. Many countries require telling them, or getting their consent.
- Anyone whose admin role allows this module can use it on every call. Reading the board and controlling calls are separate permissions (read and write).
- Each listen, join and transfer is written to the system log under `ModuleCallControl`, with the user who did it.
- Calls that are still ringing or waiting in a queue or menu are shown, but cannot be controlled yet.

## REST API

| Request | Body |
| --- | --- |
| `GET /pbxcore/api/v3/module-call-control/calls` | |
| `POST /pbxcore/api/v3/module-call-control/calls/{id}:listen` | `extension` |
| `POST /pbxcore/api/v3/module-call-control/calls/{id}:join` | `extension` |
| `POST /pbxcore/api/v3/module-call-control/calls/{id}:transfer` | `party` (`src` or `dst`), `number` |

## Development

- `php tests/run.php` runs the tests. They use a simulated Asterisk, not a PBX.
- The page script is written in `public/assets/js/src` and compiled with Babel (preset `airbnb`) to `public/assets/js`. The PBX loads only the compiled file.
