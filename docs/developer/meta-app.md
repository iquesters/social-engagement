# Setting up the Meta app

1. Have an Instagram **business** account for the platform, linked to a Facebook Page.
2. On developers.facebook.com make an app with **Facebook Login**.
3. Add the address shown on **Instagram gallery** (as super-admin, with *All organisations* chosen) to *Valid OAuth redirect URIs*.
4. In **Modules > Settings > social-engagement** enter the app's id and secret and the platform's Instagram name, and switch `enabled` on.
5. On **Instagram gallery**, press **Connect Instagram**.

Permissions asked: `pages_show_list`, `pages_read_engagement`, `instagram_basic`, `instagram_manage_comments` (Meta wants the last one for reading tagged posts; nothing is written). Accounts of people outside the app's own roles need Meta's App Review and Business Verification.

## Checked with a real account (25 Dec 2026, app in Development mode)
- `http://localhost` works as the return address without entering it.
- Facebook can leave a chosen Page out of `me/accounts` (seen with one owned by a business), so the chosen Pages are also asked one by one.
- Posts of **personal** accounts are listed, a few minutes after they are posted or tagged.
- A post that only names the account in its caption is **not** listed: it must be tagged on the photo.

## Still to check with a real account
- An organisation connecting its own account.
- Whether old posts stay in the list (a post missing from complete lists for 24 hours is deleted here).
- That Meta agrees with showing the posts: its policy limits only displaying people's content.
