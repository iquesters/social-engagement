# Setting up the Meta app

1. Have an Instagram **business** account for the platform, linked to a Facebook Page.
2. On developers.facebook.com make an app with **Facebook Login**.
3. Add the address shown on **Photo gallery** (as super-admin, with *All organisations* chosen) to *Valid OAuth redirect URIs*.
4. In **Modules > Settings > social-engagement** enter the app's id and secret and the platform's Instagram name, and switch `enabled` on.
5. In the Meta app, open **Use cases > Customize** (Instagram) and find **Configure webhooks**. Enter the callback address and the verify token shown on **Photo gallery**, and subscribe to the field `mentions`. The address must be public HTTPS. Add `pages_manage_metadata` too: it belongs to the use case *Manage everything on your Page*.
6. On **Photo gallery**, press **Connect Instagram**. This also asks Meta to send this account's messages (`subscribed_apps`).

Permissions asked: `pages_show_list`, `pages_read_engagement`, `pages_manage_metadata` (for the messages), `instagram_basic`, `instagram_manage_comments` (Meta wants it for reading posts that name you). Nothing is ever posted. Publish the app: Meta sends messages about real posts only then.

## Checked with a real account (25 Dec 2026)
- Meta's message came within seconds of a **personal** account's post, after the app was published, without App Review. A post made before that brought none.
- `http://localhost` works as the return address without entering it.
- Facebook can leave a chosen Page out of `me/accounts` (seen with one owned by a business), so the chosen Pages are also asked one by one.
- A **personal** account's post that names us only in its caption can be read, with its link and picture.
- About a post that was deleted, or whose account was made private, Instagram answers code 10, "This is not a valid organic media." (26 Dec 2026).

## Still to check with a real account
- That Meta agrees with showing the posts: its policy limits only displaying people's content.
