# The phone app

One app for iPhone and Android, for buyers and for agents. Built with Expo (React Native). It holds no business rules: it asks our own API, and the website and the app always give the same answer.

```sh
npm ci
npm run check                                   # style, types and tests
SRE_SITE=http://192.168.1.20:8000 npx expo start # your computer's own address, so a phone can reach it
```

| Folder | What it holds |
|---|---|
| `src/app/` | One file for each screen |
| `src/ui/` | Buttons, cards, sheets. The look is locked here |
| `src/lib/` | The API, the session, links, push, dates |
| `src/brand.ts` | Made from `shared/brand` with `npm run brand`. Do not edit |
| `try/` | The walk on a phone made of software, in the checks |

- **Silka** is a paid font. Put `Silka-Regular.ttf`, `Silka-Medium.ttf`, `Silka-SemiBold.ttf` and `Silka-Bold.ttf` in `assets/fonts/` on the computer that makes the build. Without them the app uses the phone's own font.
- Keys and signing files never go in this folder. See [docs/app-stores.md](../docs/app-stores.md).
- `npx expo export -p web` makes a web copy to look at screens. The map and the camera need a phone.
