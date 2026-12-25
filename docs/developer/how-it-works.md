# How it works

| Part | Does |
|---|---|
| `Instagram\InstagramClient` | Every call to Meta. Read only; tokens never in an address |
| `Support\Connector` | Connect and disconnect (OAuth, with a secret that works once) |
| `Support\Hashtags` | Makes, changes and ends hashtags |
| `Support\Reader` | Reads the lists, matches, saves, deletes what is gone |
| `Support\Moderation` | Show, hide, report |
| `Support\PublicGallery` | What visitors get |

`social-engagement:read` runs every five minutes and reads once every `read_minutes`; `--now` reads at once. Photos and videos aren't copied: `media_url` is Instagram's own address. It stops working after a while, so each reading saves a fresh one for the posts it lists (the newest `read_pages` x 50 of each account). For older posts, or while a connection is broken, a picture can disappear: then show the text and the link.

## API
`/api/social-engagement/v1/public/`

| Call | Gives |
|---|---|
| `GET events/{uid}/gallery?page=1` | `how_to`, `posts`, `total`, `page`, `last_page`, `report_reasons`, `disclaimer`; **null: show no gallery** |
| `GET organisations/{uid}/gallery?page=1` | The same, without `how_to` |
| `POST posts/{uid}/report` | Signed in only. `reason` (one of `report_reasons`), `note` (optional) |

Always show the disclaimer, a link to the original and *Report* with the posts.

## Tables
`social_accounts`, `social_galleries`, `social_hashtags`, `social_posts`, `social_post_placements` (where a post shows), `social_post_reports`. The words of the statuses are master data lists.
