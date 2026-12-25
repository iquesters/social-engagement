# Setting up the Meta app

1. Have an Instagram **business** account for the platform, linked to a Facebook Page.
2. On developers.facebook.com make an app with **Facebook Login**.
3. Add the address shown on **Instagram gallery** (as super-admin, with *All organisations* chosen) to *Valid OAuth redirect URIs*.
4. In **Modules > Settings > social-engagement** enter the app's id and secret and the platform's Instagram name, and switch `enabled` on.
5. In the Meta app, open **Webhooks** and choose **Instagram**. Enter the callback address and the verify token shown on **Instagram gallery**, and subscribe to the field `mentions`. The address must be public HTTPS.
6. On **Instagram gallery**, press **Connect Instagram**. This also asks Meta to send this account's messages (`subscribed_apps`).

Permissions asked: `pages_show_list`, `pages_read_engagement`, `pages_manage_metadata` (for the messages), `instagram_basic`, `instagram_manage_comments` (Meta wants it for reading posts that name you). Nothing is ever posted. Meta sends messages to an app that is published (Live). Accounts of people outside the app's own roles need Meta's App Review and Business Verification.

## Checked with a real account (25 Dec 2026, app in Development mode)
- `http://localhost` works as the return address without entering it.
- Facebook can leave a chosen Page out of `me/accounts` (seen with one owned by a business), so the chosen Pages are also asked one by one.
- A **personal** account's post that names us only in its caption can be read, with its link and picture.

## Still to check with a real account
- That Meta really sends the message for a personal account's post.
- What Instagram answers about a post that was deleted or made private (taken here as error 100).
- An organisation connecting its own account.
- That Meta agrees with showing the posts: its policy limits only displaying people's content.
