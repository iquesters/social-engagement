# iquesters/social-engagement

Instagram galleries for organisations and their events: people post with the event's hashtag, and their posts show on the event's page.

## How a post gets into a gallery

It needs all three:

1. the **event's hashtag** in the caption;
2. the **organiser**: their Instagram name in the caption, or tagged on the photo when they connected their own account;
3. the **platform's account**, tagged on the photo or named in the caption (setting `platform_tag_required`).

## Install

```bash
composer require iquesters/social-engagement
php artisan migrate
php artisan social-engagement:seed
```

The scheduler must run (`social-engagement:read`, `social-engagement:prune`). Works with `iquesters/event`; with `iquesters/notifications` the admins also get emails.

## Docs

- [Using the gallery](docs/user/instagram-gallery.md)
- [Setting up the Meta app](docs/developer/meta-app.md)
- [How it works, and the API](docs/developer/how-it-works.md)
