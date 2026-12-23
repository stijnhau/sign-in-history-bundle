# stijnhau/sign-in-history-bundle

Sign-in history and multi-account detection for Symfony apps: records the IP
address, browser and device of every sign-in, and shows which accounts share
them. Shared by CityWars, Crime-Life and F1Manager.

| Piece | What it does |
| --- | --- |
| `Model\AbstractSignInRecord` | Doctrine mapped superclass: user, source (login or device check), IP address, user agent, device fingerprint, when. The app maps a concrete subclass. |
| `Service\SignInRecorder` | Makes the records. Every login is recorded by itself, whichever authenticator it came through; with scheb/2fa-bundle, once the code is in. |
| `Service\SignInHistory` | `recentFor()` a user, `forget()` a user, `purgeExpired()`. |
| `Service\LinkedAccounts` | `of()`: every account that shares an IP address or device with a user. `pairs()`: all such pairs. |
| `assets/device_check.js` | Computes the device's fingerprint once per browser session and sends it in. |
| `Messenger\PurgeSignInRecords` | Deletes records older than the retention period. |

It only reports. A shared IP address is as likely a household, a school or a
mobile network as one person with two accounts, which is why each link says how
many accounts use that address (`accountsOnBusiestIp`). Two devices of the same
model can have the same fingerprint too. Let a person decide.

There's no ready-made UI: each app shows the results on its own admin pages.

## Install

```sh
composer require stijnhau/sign-in-history-bundle
```

1. The user entity implements `Stijnhau\SignInHistoryBundle\Model\SignInUserInterface` (`getId()`).
2. Map a record entity:

   ```php
   #[ORM\Entity]
   #[ORM\Index(columns: ['ip_address'])]
   #[ORM\Index(columns: ['fingerprint'])]
   #[ORM\Index(columns: ['created_at'])]
   class SignInRecord extends AbstractSignInRecord {}
   ```

3. Configure `config/packages/stijnhau_sign_in_history.yaml`:

   ```yaml
   stijnhau_sign_in_history:
       user_class: App\Entity\User
       record_class: App\Entity\SignInRecord
       retention: 90 days
       dedupe_window: 24 hours        # the same IP address and device again: no new record
       csrf_token_id: device_check
       canvas_text: 'Sign-in 🎲 42'   # part of the fingerprint: changing it changes every device's
   ```

4. Import the route in `config/routes/stijnhau_sign_in_history.yaml`:

   ```yaml
   stijnhau_sign_in_history:
       resource: '@StijnhauSignInHistoryBundle/config/routes.php'
       prefix: /security
   ```

5. `bin/console make:migration`. The bundle ships no migrations.
6. Put `{{ sign_in_device_check() }}` in the `<head>` of the pages signed-in users land
   on, and load the script there. From your own JavaScript, with AssetMapper:

   ```js
   import '@stijnhau/sign-in-history-bundle/device_check.js';
   ```

   or without an importmap:

   ```twig
   <script type="module" src="{{ asset('@stijnhau/sign-in-history-bundle/device_check.js') }}"></script>
   ```

7. Delete old records daily, for example from your schedule:

   ```php
   ->add(RecurringMessage::every('1 day', new PurgeSignInRecords()))
   ```

   Without Messenger, call `SignInHistory::purgeExpired()` from a cron job.

Behind a reverse proxy, set `framework.trusted_proxies`. Otherwise every user
has the proxy's IP address, and all accounts look linked.

## Ranking pairs

`LinkedAccounts::pairs()` puts the most shared devices first. To rank by
something of your own, such as the money that moved between two accounts, pass a
query that gives each pair a score (`user_a` is the lower id):

```php
$accounts->pairs(scoreSql: 'SELECT LEAST(from_id, to_id) AS user_a, GREATEST(from_id, to_id) AS user_b, SUM(amount) AS score
                            FROM transfer GROUP BY 1, 2');
```

It becomes part of the SQL, so never put user input in it.

## Privacy

IP addresses and device fingerprints are personal data. Say in your privacy
policy that you collect them, why, and for how long. The browser sends only a
SHA-256 hash of the device's traits, never the traits themselves.

- Deleting the user's row deletes their records. If you anonymise accounts
  instead, call `SignInHistory::forget()`.
- For a data export, `SignInHistory::recentFor($user, null)` returns everything.
- An admin impersonating a user (`switch_user`) is never recorded as that user.

## Development

```sh
composer install
vendor/bin/phpunit
```

The tests use SQLite; set `TEST_DATABASE_URL` to run them on another database.

## License

MIT, see [LICENSE](LICENSE).
