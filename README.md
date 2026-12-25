# iquesters/social-engagement

Instagram galleries for organisations and their events: people post with the event's hashtag, and their posts show on the event's page.

## How a post gets into a gallery

It needs all three:

1. the **event's hashtag** in the caption;
2. the **organiser's Instagram name** in the caption;
3. the **platform's Instagram name** in the caption (setting `platform_tag_required`).

Meta tells the app about each post that names a connected account (a webhook); nothing asks Instagram on a timer.

## Install

```bash
composer require iquesters/social-engagement
php artisan migrate
php artisan social-engagement:seed
```

A queue worker must run (it reads the posts), and the scheduler (`social-engagement:prune`, once a day). Meta needs a public HTTPS address: see [Setting up the Meta app](docs/developer/meta-app.md). Works with `iquesters/event`; with `iquesters/notifications` the admins also get emails.

## Docs

- [Using the gallery](docs/user/instagram-gallery.md)
- [Setting up the Meta app](docs/developer/meta-app.md)
- [How it works, and the API](docs/developer/how-it-works.md)
