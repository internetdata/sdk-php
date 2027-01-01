# Changelog

What each release changed for you, newest first. Each line is a commit's summary, linked to its full description and diff. Releases before 2.2.2 are described by their release commits.

## 4.0.0 - 2027-01-01

### Breaking changes

- Read credentials through methods to keep them out of PHP dumps ([`9ae601d`](https://github.com/internetdata/sdk-php/commit/9ae601d36b73d60d095d7f80465166a85787749a))
- Return immutable dates and require AS country and RPKI status ([`61db2a9`](https://github.com/internetdata/sdk-php/commit/61db2a94d1dfe4bc3d4ac35ee6f975f85b8e6367))
- Remove retired hosted domain fields and CapReachedException ([`662d635`](https://github.com/internetdata/sdk-php/commit/662d635f1ef5cb19b2a4e31e75b6f54e478afa3a))
- Use the connection's address when X-Forwarded-For is too short ([`43c7518`](https://github.com/internetdata/sdk-php/commit/43c7518002d11caf1652445f0ddb489f28e3a972))

With a positive `depth`, a short header used to select the leftmost address, which a visitor can write. A missing or short header now selects the connection's own address and the middleware logs one warning. Set `depth` to the number of trusted proxies that add an address. To check it, send a request without `X-Forwarded-For` through your proxies and count the addresses your app receives.

A depth that's too high can make every visitor look like your proxy, so a rule that blocks hosting networks could block everyone. If the visitor supplies enough extra entries, the middleware can use an address they chose without warning. Only let your trusted proxies reach the app.

Version 4 requires PHP 8.3 or newer. [Upgrading from 3.x](https://github.com/internetdata/sdk-php/blob/v4.0.0/README.md#upgrading-from-3x) lists the new methods and shows how to read a date or handle a spent quota.

### Fixes

- Recognize BarefootBuyer and Belby crawlers with allowBots ([`6df7a93`](https://github.com/internetdata/sdk-php/commit/6df7a933f4b9ee0b212b8df66cdf64ab765b8c4b))

## 3.10.3 - 2027-01-01

### Fixes

- Reject backslashes and control characters before a base URL's path ([`bf76479`](https://github.com/internetdata/sdk-php/commit/bf764790f2e801f4cef317ae7bbaf553f9b6edd6))
- Hide sign-in secrets in var_dump and print_r ([`38cb6e5`](https://github.com/internetdata/sdk-php/commit/38cb6e5f302629c65c1230e9c79736eb11df6a4d))
- Ignore empty alternatives and reject malformed block conditions at setup ([`42c12d5`](https://github.com/internetdata/sdk-php/commit/42c12d5a7ec4ab239c714ee261eea6df2f75f456))
- Keep the other batch results when one error is unreadable ([`758c68a`](https://github.com/internetdata/sdk-php/commit/758c68aeb831510d119d87fc5918dacddb57d993))
- Treat a Retry-After beyond PHP_INT_MAX as a spent quota ([`97ce994`](https://github.com/internetdata/sdk-php/commit/97ce994f236f0335c9a029c98a41757bbf4f1925))
- Middleware: recognize three more crawlers ([`36b3c39`](https://github.com/internetdata/sdk-php/commit/36b3c39291128e94a0ce38a7c3af7842a6c95b27))
- Recognize more crawlers when allowBots is enabled ([`492831e`](https://github.com/internetdata/sdk-php/commit/492831e558143cc37739140273f7ddae4fb8dbfc))

## 3.10.2 - 2026-12-30

### Fixes

- Refuse every unencoded @ after a base URL's host ([`8e5ab2e`](https://github.com/internetdata/sdk-php/commit/8e5ab2e67e9c75d31b6c5b92ee56269a058fadea))
- Options written as JSON show neither the API key nor a base URL's login ([`628905f`](https://github.com/internetdata/sdk-php/commit/628905fab97f08ae65bbf665ebb779d8d114ebd3))
- Keep a connection failure's class and error number ([`fb2f475`](https://github.com/internetdata/sdk-php/commit/fb2f47558b5339721ab59946879995caabbb9366))
- Keep the error number of a refused certificate or a reset connection on Guzzle 7 ([`7ed6c21`](https://github.com/internetdata/sdk-php/commit/7ed6c215c4b0e63d457ec29c9ddc3bfa15cc6d1a))
- Take the published spec of 2026-12-29: new words for a low ISP proxy confidence ([`1b34d05`](https://github.com/internetdata/sdk-php/commit/1b34d0554e999dd5d2c8a71d629dec592d70db45))
- Middleware: recognize more crawlers ([`3a4f772`](https://github.com/internetdata/sdk-php/commit/3a4f7724c363bd8cc0558c03fb6ed4c8c89f7f79))

## 3.10.1 - 2026-12-29

### Fixes

- Middleware: read a client address written with its port ([`4f6df21`](https://github.com/internetdata/sdk-php/commit/4f6df216891d2c38f464e9eb712a56ac2a414f64))
- Refuse a base URL whose password holds a raw /, ? or # ([`c21fd48`](https://github.com/internetdata/sdk-php/commit/c21fd485d30010cf46b36dae750a356f7b2af18d))
- Refuse an @ in the path of a base URL that names a port and no login ([`3d9f7af`](https://github.com/internetdata/sdk-php/commit/3d9f7af5a1751fa158092082da5852644014a52e))
- Send a batch's user agents as an object when a line is a whole number ([`34674a9`](https://github.com/internetdata/sdk-php/commit/34674a962bbd235fe5690900b3c729b96ef600f5))
- Middleware: recognize three more crawlers ([`aba2fc7`](https://github.com/internetdata/sdk-php/commit/aba2fc77941de963684a356980e2a6ebb9181c6c))

## 3.10.0 - 2026-12-28

### Features

- Take API spec 2026.12.27.2: a proxy's match says how the address matched ([`6697d2d`](https://github.com/internetdata/sdk-php/commit/6697d2d18bed7525055b312bd5b996cd7f89aeff))

### Fixes

- Keep very long batch lines from failing the addresses sent with them ([`413e4a7`](https://github.com/internetdata/sdk-php/commit/413e4a713c78c0e323c072d3960b26a3c6673a8f))
- Refuse a base URL whose host every request would fail on ([`79b04a4`](https://github.com/internetdata/sdk-php/commit/79b04a476bc45bc13b572777d2f76fcc7751a170))
- Refuse a download redirect that is no whole http or https URL ([`0311fb6`](https://github.com/internetdata/sdk-php/commit/0311fb681661c67fabd01edefecf66e91cb34895))
- Middleware: recognize five more crawlers ([`f87e5b4`](https://github.com/internetdata/sdk-php/commit/f87e5b4f0dac37779cb2fb427aba7f555408ac69))

## 3.9.1 - 2026-12-27

### Fixes

- Refuse a base URL no request can be sent to when the client is built ([`b5ded1d`](https://github.com/internetdata/sdk-php/commit/b5ded1d1105a835256291d868d06b6590b525b0d))
- Refuse a base URL whose host Guzzle will not send to ([`069c98d`](https://github.com/internetdata/sdk-php/commit/069c98d57ffff43ce019af8d1d858b7e47e47404))
- Keep a password holding a / out of a failed call's error ([`92cbe12`](https://github.com/internetdata/sdk-php/commit/92cbe1211e65423664bfa0cb9dcbccf49d539be2))
- Middleware: log nothing for a 404 to a zoned address ([`7cf1730`](https://github.com/internetdata/sdk-php/commit/7cf17301a44386c2598f87d1270a0ca6cd26e00a))
- OAuth: sign in at the apex when an api. base URL holds a login ([`1dba0c6`](https://github.com/internetdata/sdk-php/commit/1dba0c6abca9aa33937d9aee7bfe3213bb4a2fa2))
- Wait out a Retry-After date by its numbers, whatever weekday it names ([`a13e558`](https://github.com/internetdata/sdk-php/commit/a13e558871f081c6912017a6479219f1d05ae81c))
- Refuse an unknown database format as a bad request ([`36df583`](https://github.com/internetdata/sdk-php/commit/36df583b328782d69d29f4bb3d7d445a5ecdede1))
- Middleware: recognize four more crawlers ([`1def8d6`](https://github.com/internetdata/sdk-php/commit/1def8d66ca258fe786ab15e23adb4e3d7c545a3e))

## 3.9.0 - 2026-12-26

### Features

- Take API spec 2026.12.25: a place carries region and coord_precision ([`4fd380e`](https://github.com/internetdata/sdk-php/commit/4fd380e5c037bed839bf0274d2e4f763125bbadd))
- Middleware: log an error when the base URL answers 404 ([`51867e4`](https://github.com/internetdata/sdk-php/commit/51867e47b9a5f2a4ec5e9810308bd4ba189ad01b))

### Fixes

- Keep the API key and a base URL's login out of dumps and errors ([`6b6dd2f`](https://github.com/internetdata/sdk-php/commit/6b6dd2fc116556afd63261e291b3593a5f67bc2e))
- Keep tokens out of a failed token exchange's error, and a mistyped login out of a dump ([`b5eee05`](https://github.com/internetdata/sdk-php/commit/b5eee057840138b18905cb96a79042f0105d9fc5))
- Keep a signed download link's query out of a failed download's error ([`b7274d9`](https://github.com/internetdata/sdk-php/commit/b7274d912fea1c39490cc4509721d2ecccd8d6e2))
- Refuse an answer missing a member it must carry, such as a key's expires ([`17778b3`](https://github.com/internetdata/sdk-php/commit/17778b345307a4548ca408cba57f45b8d1b40c0a))
- Refuse an answer with a null the API never sends ([`2a3545d`](https://github.com/internetdata/sdk-php/commit/2a3545d9cee38374947278800f5884ebe27254c7))
- Keep the caller's text out of the not-an-address message ([`a8b7729`](https://github.com/internetdata/sdk-php/commit/a8b77292abda7e2a690b29636ed3220adb5b1f6a))
- Keep a batch whole when an address or User-Agent is not UTF-8 ([`1ab6131`](https://github.com/internetdata/sdk-php/commit/1ab6131402d97625e4ed6954ce3da6f4b090163b))
- Refuse '.' and '..' as a domain, which looked up another path ([`5912f45`](https://github.com/internetdata/sdk-php/commit/5912f450ed4f01aff60ee5fb12ed9d30faa8a5e4))
- OAuth: a revocation answered by a redirect is an error, not a sign-out ([`9132760`](https://github.com/internetdata/sdk-php/commit/913276086c076d062bd815e1c06f7677f648fd03))
- OAuth: refuse an empty object where an answer's list belongs ([`c0df0f6`](https://github.com/internetdata/sdk-php/commit/c0df0f6edc4bd43c0ad01cfbd8a2ffe00f9331bd))
- Middleware: stop a block condition on raw matching any value in the answer ([`ebddefc`](https://github.com/internetdata/sdk-php/commit/ebddefcdfbc1e0443733ba05af26db990a0f769d))
- Middleware: recognize eight more crawlers ([`66250fc`](https://github.com/internetdata/sdk-php/commit/66250fcc5a94cf6dda5eeb651dc580ce24557c9f))
- Middleware: recognize seven more crawlers ([`38ab922`](https://github.com/internetdata/sdk-php/commit/38ab92215ce367748a7263472407b68329a3bd36))

## 3.8.0 - 2026-12-24

### Features

- Middleware: say when a crawler's agent was kept off the lookup ([`0e49e50`](https://github.com/internetdata/sdk-php/commit/0e49e506acc04faf162899a5b450484b44c4e62f))

### Fixes

- End a download on Guzzle 8 when storage never answers, at the timeout ([`327a415`](https://github.com/internetdata/sdk-php/commit/327a415eda0968a6732d94df4290eac74514df7b))
- Count a signal handler's time inside the device poll's wait ([`e7706de`](https://github.com/internetdata/sdk-php/commit/e7706dec27e0caa062071a2e18b9d05241504dfa))

## 3.7.1 - 2026-12-24

### Fixes

- End the device poll when a wait runs to its deadline, whatever the clock reads ([`38af357`](https://github.com/internetdata/sdk-php/commit/38af3573dc736b98bc67439880b2572fd1672ac1))
- A signal no longer cuts the device poll's wait short ([`bb661a1`](https://github.com/internetdata/sdk-php/commit/bb661a1053998ef51cad5ea224c0b5a8fccc8c9a))

## 3.7.0 - 2026-12-24

### Features

- Middleware: log a refused key, a failed lookup and a missing key ([`8f1442c`](https://github.com/internetdata/sdk-php/commit/8f1442c9213b2a227b590de810b322c0c2e13885))
- Middleware: report a misspelled bound operator by its path ([`adb3981`](https://github.com/internetdata/sdk-php/commit/adb39818f8185b584a8fe8ea831095dcf3c4900e))

### Fixes

- Middleware: send at most the first 1,024 bytes of a User-Agent ([`c414bb3`](https://github.com/internetdata/sdk-php/commit/c414bb33a1a87608e837c817fd2923b9c8366b80))
- Middleware: refuse a skip or an ipSelector that cannot be called when it is built ([`fcef017`](https://github.com/internetdata/sdk-php/commit/fcef017daf732e375af1c6d3d6b22fe44d4bed72))
- Middleware: refuse an onWarn or onError that cannot be called, too ([`f6669e4`](https://github.com/internetdata/sdk-php/commit/f6669e4e123c11fc9a60277d9745d98045d3d322))
- Middleware: allowBots sends the User-Agent of 8 more named crawlers ([`8591eda`](https://github.com/internetdata/sdk-php/commit/8591eda68e114a19f53397d83b20b12345220698))
- Refuse a NaN or infinite cache TTL when the client is built ([`ad1577d`](https://github.com/internetdata/sdk-php/commit/ad1577d1f3ffae96c80c356be95708fdf38301d0))
- Refuse a batch entry that is not a string before anything is sent ([`3a7e4a3`](https://github.com/internetdata/sdk-php/commit/3a7e4a3e4e1faa86a29d41d843285836eeeb699d))
- Refuse a build that ends in a newline before the request ([`2158788`](https://github.com/internetdata/sdk-php/commit/2158788b188d234c1b5bf8ab73a4c66c2c021896))
- Name the SDK in the User-Agent of a database transfer ([`899c20a`](https://github.com/internetdata/sdk-php/commit/899c20ab4ed289b00525f2693d6ab1087cef2eb6))

## 3.6.3 - 2026-12-23

### Fixes

- Middleware: allowBots remembers only a public address ([`f3c43e7`](https://github.com/internetdata/sdk-php/commit/f3c43e70c79794ec9f97b7435a7697a9dbe7c762))
- Middleware: name a zoned address without its zone in the warning ([`c0db219`](https://github.com/internetdata/sdk-php/commit/c0db219854794dd57dd48154963c64602d3611b0))
- Middleware: warn of a non-public client address once, whatever the address ([`c3caba1`](https://github.com/internetdata/sdk-php/commit/c3caba11dc5e84260e745dca5aca021636a49c0a))
- Judge a zoned IPv6 address without its zone ([`ec9a6ab`](https://github.com/internetdata/sdk-php/commit/ec9a6ab6bf88a791d375c50006cf4f7b4cd47b90))
- Cache: one entry for every spelling of an IPv6 address ([`bd5f5c5`](https://github.com/internetdata/sdk-php/commit/bd5f5c5ad7536ade996383063bfc3147bc263b4a))
- Spec 2026.12.22.2: a spent quota, and is_tor as any Tor node ([`243a33d`](https://github.com/internetdata/sdk-php/commit/243a33d1d9d9729c0468ee4016154fda216fc2c5))
- Middleware: allowBots sends the User-Agent of 14 more named crawlers ([`90a6121`](https://github.com/internetdata/sdk-php/commit/90a61214b611007aa54fb6da10c551c6731ade01))
- Spec 2026.12.22: the 429 for keyless lookups, and how sure a confidence is ([`e76a716`](https://github.com/internetdata/sdk-php/commit/e76a716e2c5b1cd8161e9d0c657b196da210cd5f))
- Middleware: allowBots sends the User-Agent of Klaviyo's crawler ([`ff5f5e9`](https://github.com/internetdata/sdk-php/commit/ff5f5e973dfb68e485d9901762d5fad7ae955821))

## 3.6.2 - 2026-12-21

### Fixes

- Middleware: a NaN bound is refused when built ([`4406af6`](https://github.com/internetdata/sdk-php/commit/4406af6117a6b0520fa4b2e9a42df63425122034))
- Middleware: allowBots sends the User-Agent of 6 more named crawlers ([`e9bb0be`](https://github.com/internetdata/sdk-php/commit/e9bb0be389d2469ed33e191331e16d46c6d89b05))
- Middleware: allowBots sends the User-Agent of 6 more named crawlers ([`0d690bb`](https://github.com/internetdata/sdk-php/commit/0d690bb7c42fcaf8103f44f311671d78868fc8dd))

## 3.6.1 - 2026-12-19

### Fixes

- Require guzzle 7.19.1 and psr7 2.13.4, past their security fixes ([`2975cf6`](https://github.com/internetdata/sdk-php/commit/2975cf68361bce21ad411c465405eb4944092a95))
- Re-pin the spec to 2026.12.19: other_origins items are int64 ([`70cc5aa`](https://github.com/internetdata/sdk-php/commit/70cc5aa153d9ccd6ef15535ae79da16c0628dacf))
- Middleware: allowBots sends the User-Agent of 7 more named crawlers ([`d7fe83b`](https://github.com/internetdata/sdk-php/commit/d7fe83bba445d4eaa7d9f12f4e0395a5b4e243d6))
- Middleware: allowBots sends the User-Agent of 2 more named crawlers ([`4807a94`](https://github.com/internetdata/sdk-php/commit/4807a94ce8577998def4c5d89dbc8790afb4b80f))
- Middleware: allowBots sends the User-Agent of 4 more named crawlers ([`b3eda23`](https://github.com/internetdata/sdk-php/commit/b3eda23f498bd43c1b7895af718e71647b0c33a3))

## 3.6.0 - 2026-12-16

### Features

- Read IP Place: isPlace and place ([`54d8b5c`](https://github.com/internetdata/sdk-php/commit/54d8b5c39af6775485e9b1176edcc86e0f55e876))

### Fixes

- A capped answer's message says the organization's quota is used up ([`5cbb427`](https://github.com/internetdata/sdk-php/commit/5cbb42711b03d6673dd54fd4959022601cdef0d2))
- Middleware: allowBots sends the User-Agent of 9 more named crawlers ([`aefea45`](https://github.com/internetdata/sdk-php/commit/aefea45de7e362d714ba51a4ea7d352389d44f38))

## 3.5.0 - 2026-12-11

### Features

- Middleware: allowBots sends the User-Agent of 5 more named crawlers ([`e119900`](https://github.com/internetdata/sdk-php/commit/e11990011922a25b28f4a3c79c49c9abe2050511))
- Five more crawler terms, and five more OAuth host test vectors ([`6972a1c`](https://github.com/internetdata/sdk-php/commit/6972a1c27e7f01ad428ed881e4de7a84d7c3b696))
- Middleware: allowBots sends the User-Agent of 9 more named crawlers ([`13f1bb4`](https://github.com/internetdata/sdk-php/commit/13f1bb481223e80e86aef5c57141649abe7e58a5))
- Read the domains an organization's IP ranges are listed under: ip_ranges.domains and a range's domain ([`770322a`](https://github.com/internetdata/sdk-php/commit/770322ae68c8e3bfb9081239e8183cec14ab8f1a))

## 3.4.1 - 2026-12-08

### Fixes

- Middleware: allowBots sends the User-Agent of 36 more named crawlers ([`965cf07`](https://github.com/internetdata/sdk-php/commit/965cf077f8280603608ff08753d28547987b518b))
- Middleware: hold each warning once an hour across requests ([`4cf4d36`](https://github.com/internetdata/sdk-php/commit/4cf4d367e008c4b560e235f68b027d2ad37af187))

## 3.4.0 - 2026-12-07

### Fixes

- Spec 2026.12.06: is_pubproxy names its 90-day window; list and downloads document a 503 ([`ff48cdc`](https://github.com/internetdata/sdk-php/commit/ff48cdc22c7412e0ad38ec966cc37d75d9dd4ae9))
- Middleware: log a spent quota (429 quota_exceeded) once a minute ([`7ea4e18`](https://github.com/internetdata/sdk-php/commit/7ea4e1846f61105b0d0888ce58f8a7d401c0c9c4))

## 3.3.0 - 2026-12-05

### Features

- Read whether an address is an ISP proxy: isIspproxy and ispproxy ([`384b2c2`](https://github.com/internetdata/sdk-php/commit/384b2c260d21435540a5b70c7b7194cc7600ae38))

### Fixes

- Docs: a free key answers the basics on its quota, and examples pass a key ([`69958ad`](https://github.com/internetdata/sdk-php/commit/69958ad6b20bdc9d9aec28f20f37e01673f12e59))

## 3.2.0 - 2026-12-03

### Features

- Add reverse_ip, reverse_asn, reverse_ns, reverse_mx and a domain's company; deprecate hosted_domains and cohosted_domains ([`95bb4b8`](https://github.com/internetdata/sdk-php/commit/95bb4b8c3ae61b6fe42a9b08c3fb77e063507756))

## 3.1.0 - 2026-11-30

### Features

- Hand back a vocabulary value the API adds as served ([`606077d`](https://github.com/internetdata/sdk-php/commit/606077dd754c70679536cc7d8b40e514a5ed7641))

### Fixes

- Spec 2026.11.29: the account endpoints take an OAuth token, members typed ([`f487d0d`](https://github.com/internetdata/sdk-php/commit/f487d0da153c3c89b1b51585954385518ae4f04b))

## 3.0.0 - 2026-11-29

### Breaking changes

- Raise quota_exceeded on an answer with cap_reached true, never retried ([`fb7ce8c`](https://github.com/internetdata/sdk-php/commit/fb7ce8cafd7f2ef8ca8b98ca602164cbdd4f939e))
- Remove trialExpired from every answer, the 60-second cap keys on capReached alone ([`41bf184`](https://github.com/internetdata/sdk-php/commit/41bf1841bf147be0fb33974d23ffff6de45ca314))
- Read every member an answer leaves out as null: the eight flags, the AS's type, company and abuse ([`0113d80`](https://github.com/internetdata/sdk-php/commit/0113d80b9c8ccf712f4ec5419cec05f7b887f1d3))
- Middleware: a capped lookup fails open with nothing attached and logs an error once a minute ([`25dc88d`](https://github.com/internetdata/sdk-php/commit/25dc88d2844282abbbbfbdfb82d249925fb1b67d))

### Features

- Spec 2026.11.29: every answer to a key carries cap_reached, trial_expired is gone ([`22b068b`](https://github.com/internetdata/sdk-php/commit/22b068bd02bb13138e41803b1c778bdfb33e7a5f))

## 2.21.0 - 2026-11-29

### Fixes

- Read an answer without the address's company and abuse contact ([`53ff421`](https://github.com/internetdata/sdk-php/commit/53ff4215a4353626f12689eb9df28460fd97c592))
- README: what a lookup without a key answers ([`1fbc129`](https://github.com/internetdata/sdk-php/commit/1fbc12932217d375496c0db3a9ae2decb7d2db4d))

## 2.20.0 - 2026-11-28

### Features

- Middleware: allowBots sends only a crawler's User-Agent, at most four an address ([`c18448a`](https://github.com/internetdata/sdk-php/commit/c18448a0355883e7fa7b62fe8933fbb778e4fac8))
- Middleware: remember an address's crawler agents across requests ([`6747f22`](https://github.com/internetdata/sdk-php/commit/6747f22eac23517cd1284286fac126b25863ff23))

### Fixes

- Middleware: a condition on the verdict is no plan gap for a request that sent no agent ([`e8a51ab`](https://github.com/internetdata/sdk-php/commit/e8a51ab3da9d31dbfe5d00098cf21865e8649e1d))
- Middleware: a bogon's answer reports no missing member ([`9c9896d`](https://github.com/internetdata/sdk-php/commit/9c9896de80daa17aa74782e0a9d74f5142b04885))
- Spec 2026.11.27: the free plan's trial is a window, not the UTC month ([`7649b24`](https://github.com/internetdata/sdk-php/commit/7649b2427ce63e77dbdffb00e9fc1f8b7e3a9ff1))

## 2.19.0 - 2026-11-27

### Fixes

- Read a keyless answer without the AS's type ([`836a5f3`](https://github.com/internetdata/sdk-php/commit/836a5f3c0fbba2c2221e5f2dd8a9a3f696f2de32))

## 2.18.0 - 2026-11-26

### Fixes

- Read a keyless answer without the bot, carrier, satellite and service flags ([`803b2dc`](https://github.com/internetdata/sdk-php/commit/803b2dc0ed3e344613112759e242ee5819212dbb))

## 2.17.0 - 2026-11-25

### Features

- Send a user agent with a lookup, and let a verified crawler through the middleware ([`26eff56`](https://github.com/internetdata/sdk-php/commit/26eff561dec124763c5e749c062ca7d789d95451))

### Fixes

- Re-pin the spec to 2026.11.25: a field is on a paid plan or the trial ([`3c6bdd7`](https://github.com/internetdata/sdk-php/commit/3c6bdd783df0803fc4f0b97993a39d87c188be01))
- Docblocks: a field on a paid plan, as the spec says it now ([`1336bae`](https://github.com/internetdata/sdk-php/commit/1336baee5338e892c4cf89f6f558bc852b2645be))

## 2.16.0 - 2026-11-24

### Features

- Match a block condition on a list member when any element matches ([`e82bc5c`](https://github.com/internetdata/sdk-php/commit/e82bc5c0b3a6a76d7dcebed302904342f487329b))

### Fixes

- Re-pin the spec to 2026.11.23: refuse a seen day that is no full-date ([`4f41522`](https://github.com/internetdata/sdk-php/commit/4f4152292a8cdc68713dcbf351625f6cef86d7ad))

## 2.15.1 - 2026-11-23

### Fixes

- Re-pin the spec to 2026.11.22: whose bot an unverified address names ([`2e65fbb`](https://github.com/internetdata/sdk-php/commit/2e65fbba7303764f6eebf24119e41f11df933647))

## 2.15.0 - 2026-11-22

### Features

- Read is_bot and the bot row, on spec 2026.11.21 ([`9aa2309`](https://github.com/internetdata/sdk-php/commit/9aa230997e2cb7b3a264f52919a24b813c13a650))
- README: the bot flag on every plan, and whose bot it is on a paid plan ([`92a03c2`](https://github.com/internetdata/sdk-php/commit/92a03c20df2b03409f064cfb7fb21c0db1638807))

### Fixes

- Describe the free plan's trial as monthly in the doc comments ([`5f72c8c`](https://github.com/internetdata/sdk-php/commit/5f72c8c9e16ca2149e95cb52939c5ea4f5d3fed8))

## 2.14.0 - 2026-11-20

### Features

- Read a paid domain answer's hosting, co-hosted domains, home page, redirects and backlinks ([`aeb305d`](https://github.com/internetdata/sdk-php/commit/aeb305d75cab380f5238af576e10f0f0edcd8e43))
- README: the paid domain answer's new members, and usage without a period ([`4cd5546`](https://github.com/internetdata/sdk-php/commit/4cd55461098ce99e313353cccea69c128354dcf6))

## 2.13.3 - 2026-11-20

### Fixes

- Re-pin the spec to 2026.11.20: the trial without a count, and no per-minute limit ([`c5fc337`](https://github.com/internetdata/sdk-php/commit/c5fc33700a4096931a69f8531db2ffb85aa0f464))

## 2.13.2 - 2026-11-19

### Fixes

- Cache a spent trial's or a reached cap's answer for a minute at most ([`4537038`](https://github.com/internetdata/sdk-php/commit/4537038692a64d6e15bdd18c9df771ba3744bdbd))

## 2.13.1 - 2026-11-18

### Fixes

- Re-pin the spec to 2026.11.17 as republished: KEY_OVER_HTTP on the account 403 ([`3b47b62`](https://github.com/internetdata/sdk-php/commit/3b47b62d1bf65ef248bda97e75ba96f40f51780f))

## 2.13.0 - 2026-11-17

### Features

- Read cap_reached on a paid answer past its overage cap ([`1fceeac`](https://github.com/internetdata/sdk-php/commit/1fceeacf5b04195dfd60a00e1889be3c0d394f58))

## 2.12.0 - 2026-11-16

### Features

- Read an AS's rank, neighbors and hosted domains, and the plan's name ([`726928f`](https://github.com/internetdata/sdk-php/commit/726928f269fe774de40fdce0b09fededc5a21df1))

## 2.11.0 - 2026-11-15

### Features

- Read hosted_domains' 10 most popular domains ([`a400851`](https://github.com/internetdata/sdk-php/commit/a400851957a024c340a269a6d91cf5ea82d252de))

### Fixes

- Name the version in the User-Agent without the tag's v ([`78f6b7f`](https://github.com/internetdata/sdk-php/commit/78f6b7ff2ea65ab62b58a42e869322ca96839919))

## 2.10.1 - 2026-11-14

### Fixes

- Re-pin the spec to 2026.11.13 as republished: the ip.lookup scope 403 ([`12a0de2`](https://github.com/internetdata/sdk-php/commit/12a0de2b11325bebbc2ee9092ea0762574219708))

## 2.10.0 - 2026-11-14

### Features

- Add the framework middleware core ([`2748464`](https://github.com/internetdata/sdk-php/commit/2748464189a1f54240961d076ec6b71779b8dd8f))

## 2.9.1 - 2026-11-13

### Fixes

- Refuse a lookup of what is not an IP address, before sending it ([`b705a6b`](https://github.com/internetdata/sdk-php/commit/b705a6bc0727c47c18097c1ad3338c37c3247075))
- Re-pin the spec to 2026.11.13 as republished: a detail requires no member ([`233be38`](https://github.com/internetdata/sdk-php/commit/233be38aeca24ef2050b29c5909223720e45348a))

## 2.9.0 - 2026-11-13

### Features

- Look up an address, an AS or a domain, on api.internetdata.io ([`69ef247`](https://github.com/internetdata/sdk-php/commit/69ef247f9f58ff4ecc8bade1c4e7d0a276a1efd6))
- Re-pin the spec to 2026.11.13: the lookups and the entitlement ([`78df64d`](https://github.com/internetdata/sdk-php/commit/78df64dba1865e3630ec687936eb11578a9ed295))

## 2.8.1 - 2026-11-09

### Fixes

- Re-pin the spec to 2026.11.08: the token and revoke descriptions ([`41706aa`](https://github.com/internetdata/sdk-php/commit/41706aa2e3d2c5e8c732ef9f5f4bf3ca53ed5445))

## 2.8.0 - 2026-11-07

### Features

- Download a named build: downloadUrl, download and downloadBytes take build ([`e5dfced`](https://github.com/internetdata/sdk-php/commit/e5dfcedecd61c275e3524a4229375882c77db1d6))

## 2.7.7 - 2026-11-06

### Fixes

- Re-pin the spec to 2026.11.05: the download's build parameter ([`7029242`](https://github.com/internetdata/sdk-php/commit/70292429ce85afb12a05e6a4c03a08755bf2619b))

## 2.7.6 - 2026-11-03

### Fixes

- Re-pin the spec to 2026.11.02: ID and IDs in its descriptions ([`d974c23`](https://github.com/internetdata/sdk-php/commit/d974c23ad9e03170ce2e0cc209f356ea32cb4dcc))
- Write ID and IDs in prose, never id or ids ([`756f216`](https://github.com/internetdata/sdk-php/commit/756f21609015117412a22618023c0e247b9761c3))

## 2.7.5 - 2026-10-29

### Fixes

- Read a lowercase t or z in a date-time, and refuse a final newline ([`0a5c53b`](https://github.com/internetdata/sdk-php/commit/0a5c53bbd1cf42a6bb538ec4ce677c1ef2c9f1b0))

## 2.7.4 - 2026-10-21

### Fixes

- Re-pin the spec to 2026.10.21: a 403 for a refused address ([`024ae08`](https://github.com/internetdata/sdk-php/commit/024ae08fb5f97e89ad11024e5d202d4677a652a4))

## 2.7.3 - 2026-10-20

### Fixes

- Refuse a database answer missing a required member or a real date ([`383ce73`](https://github.com/internetdata/sdk-php/commit/383ce735807a0840d25d6985d042e9a89e2cff45))

## 2.7.2 - 2026-10-19

### Fixes

- Refuse a null list entry or map value in a database answer ([`75ca536`](https://github.com/internetdata/sdk-php/commit/75ca5360df5c95fe3a530190c3443e138c3c73f0))

## 2.7.1 - 2026-10-18

### Fixes

- Fail a transfer Guzzle cuts short as a network error ([`e706ac8`](https://github.com/internetdata/sdk-php/commit/e706ac84f191d1a16db7a201b18abf55a89eb10f))
- Re-pin the spec to 2026.10.18: client_id_issued_at is int64 ([`dd904b4`](https://github.com/internetdata/sdk-php/commit/dd904b49eb4e98018497972a207cdf7cc560fb9b))

## 2.7.0 - 2026-10-18

### Features

- Add oauth->register, for RFC 7591 dynamic client registration ([`9719b8e`](https://github.com/internetdata/sdk-php/commit/9719b8e58c2e24fc27e89ed72fff908c53a62320))

## 2.6.1 - 2026-10-17

### Fixes

- Refuse a database answer whose member has the wrong type ([`c7f4e69`](https://github.com/internetdata/sdk-php/commit/c7f4e693b196dfeeb893210cc8fa7b19df6b6123))

## 2.6.0 - 2026-10-17

### Features

- Re-pin the spec to 2026.10.16: dynamic client registration ([`bc7e343`](https://github.com/internetdata/sdk-php/commit/bc7e3436fa6064ad66bb9dcd7899a0c6d258d063))

## 2.5.5 - 2026-10-16

### Fixes

- Re-pin the spec to 2026.10.15: three descriptions in US spelling ([`f4205c7`](https://github.com/internetdata/sdk-php/commit/f4205c74136755aca75f3df9a60885251bf35dd9))

## 2.5.4 - 2026-10-15

### Fixes

- Retry an unreadable answer to OAuth discovery and device authorization ([`9607f30`](https://github.com/internetdata/sdk-php/commit/9607f304e25c0166ceb636e13f6c0070456a3aca))

## 2.5.3 - 2026-10-13

### Fixes

- Re-pin the spec to 2026.10.13: Open databases come with a license ([`3391523`](https://github.com/internetdata/sdk-php/commit/33915239c4a6b025bafd21723f5b4a7f8f579dc8))

## 2.5.2 - 2026-10-10

### Fixes

- Send the API key trimmed, none for blanks, and refuse a control character ([`4881642`](https://github.com/internetdata/sdk-php/commit/4881642ed72a35d790574977a2e05227c39da768))
- Read a Retry-After date only when it names a real day ([`b7e996c`](https://github.com/internetdata/sdk-php/commit/b7e996c0fcf8e71b3a4ee9ed66739d9c80778c4a))

## 2.5.1 - 2026-10-10

### Fixes

- Re-pin the spec to 2026.10.09: rotating a key needs apikeys.reveal ([`5e813dc`](https://github.com/internetdata/sdk-php/commit/5e813dc4aa2615c52b6b9ae645a5067022c196f7))

## 2.5.0 - 2026-10-09

### Features

- Re-pin the spec to 2026.10.08, adding the Open databases' open flag ([`d9671ee`](https://github.com/internetdata/sdk-php/commit/d9671eec88363cd8803556a43bd9a3924f509560))

### Fixes

- Carry renews_at and notice_due_at on Database ([`93266f1`](https://github.com/internetdata/sdk-php/commit/93266f1f8c2fb1617cfac9d20944d18aaec85253))

## 2.4.3 - 2026-10-08

### Fixes

- Retry an unreadable download link answer, as a server_error ([`42d0be9`](https://github.com/internetdata/sdk-php/commit/42d0be9a99af70dcc13180c7ed6703680b1ee7ac))

## 2.4.2 - 2026-10-07

### Fixes

- Retry a database answer the call cannot read, as a server_error ([`a59828d`](https://github.com/internetdata/sdk-php/commit/a59828d1d0bbc81fb88a2f29d7ca26fa2739680c))
- Read a Retry-After as seconds or an HTTP date, and nothing else ([`d2d9c89`](https://github.com/internetdata/sdk-php/commit/d2d9c89e7a72100eb328d3445fcc930057228db1))

## 2.4.1 - 2026-10-04

### Fixes

- Re-pin the spec to 2026.10.03: metadata needs no license ([`614b615`](https://github.com/internetdata/sdk-php/commit/614b615b3e37a9ef76f43d9e1dbf29bf3cd5f3d7))

## 2.4.0 - 2026-09-29

### Features

- Add the authorization code sign-in, with PKCE ([`89af9ae`](https://github.com/internetdata/sdk-php/commit/89af9aee7f75c8d396126eedb850c10f500e33a1))

## 2.3.1 - 2026-09-29

### Fixes

- README: link the evaluation request, not a mailbox ([`0aae01d`](https://github.com/internetdata/sdk-php/commit/0aae01d6cef635c56c10e3351f74cd6b97f02bbf))

## 2.3.0 - 2026-09-27

### Features

- Re-pin the spec to 2026.09.26, adding its evaluation-sample fields ([`c12f5bd`](https://github.com/internetdata/sdk-php/commit/c12f5bdf1287bc3a65d065de42f978642e1f786f))

## 2.2.2 - 2026-09-25

### Fixes

- Bound Retry-After and the poll's sleep, refuse a timeout where set ([`25ff15d`](https://github.com/internetdata/sdk-php/commit/25ff15d661fb68946f0b0ac588a1fa95e04bf007))
