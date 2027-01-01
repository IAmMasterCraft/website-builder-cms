# Two-step login

With two-step login on, an admin needs two things to log in: the password,
and a 6-digit code from an app on their phone. Somebody who steals or guesses
a password still cannot get in.

It is **off** until a super admin switches it on. It then applies to every
admin and super admin. Members are never asked.

## Switching it on *(super admin)*

1. Install an authenticator app on your phone, for example Google
   Authenticator, Microsoft Authenticator or 1Password.
2. On the **Overview**, find **Two-step login** and choose **Switch on**.
3. Scan the QR code with the app.
4. Type your password and the 6-digit code the app shows, then **Switch on**.
5. Save the ten **recovery codes**. They are shown only once.

You set up your own phone first, so switching it on can never lock you out.
The other admins are asked to set up theirs the next time they open the admin
area. The screen lists who has not done it yet.

## Logging in

After your password, type the code from the app. Each code works once and
changes every 30 seconds. After 10 wrong codes, wait 15 minutes;
after 50 in a day, wait until the next day. You get an email when that happens,
because whoever is typing codes knows your password.

Without your phone, type one of your recovery codes instead. Each works once.

## A new phone

**My profile → Two-step login → Manage**, then **Set up another phone**. It
asks for your password and a code from the old phone, or a recovery code. You
get new recovery codes, and your other browsers are logged out.

On the same screen, **Make new codes** replaces your recovery codes.

## An admin lost their phone and their recovery codes

Another super admin can help: **Users → the person → Reset two-step login**.
Make sure it is really them first, for example by phoning them. They set it up
again at their next login, and get an email saying it was reset.

If no super admin can log in, your technical person has two ways back in:

```bash
php bin/two-step-reset name@example.org   # one admin sets it up again
```

Or add `'two_step' => false,` to `config.php`. That switches it off for
everyone. Remove the line once you are back in.

## Switching it off *(super admin)*

**Overview → Two-step login → Switch off or manage**. It asks for your
password and a code. Authenticators are kept, in case you switch it on again.

If codes are never accepted, check that the phone sets its clock
automatically: codes depend on the time.
