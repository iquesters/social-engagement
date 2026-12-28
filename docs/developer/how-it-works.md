# How it works

| Part | Does |
|---|---|
| `Instagram\InstagramClient` | Every call to Meta. Never posts anything; tokens never in an address |
| `Support\Connector` | Connect and disconnect the platform's account (OAuth, with a secret that works once) |
| `Support\Hashtags` | Makes and ends hashtags; one is never changed |
| `Support\Webhook` | Meta's messages: checks the signature, queues `Jobs\ReadMentionJob` for each post |
| `Support\Reader` | Reads a post, matches, saves; checks older posts again; notes what is gone |
| `Support\Moderation` | Show, hide, report |
| `Support\PublicGallery` | What visitors get |
| `Support\SocialNotifications` | The email to the admins about a reported post, sent on the hook `social-engagement.post.reported` by `iquesters/notifications` |

## From Instagram to the page
1. Someone names the platform's account in a post. Meta calls `POST /social-engagement/webhook`, signed with the app's secret.
2. The queued job `ReadMentionJob` reads that post (`mentioned_media`) and puts it in the gallery of the event with its hashtag. Instagram doesn't find it yet: up to 5 tries. Instagram doesn't answer, or someone has to connect again first: tried for 7 days, because Meta tells us only once.
3. Meta doesn't tell when a post is changed or deleted, and photos aren't copied: `media_url` is Instagram's own address, which runs out after some days. So when someone opens a gallery, the posts on that page (12) are asked about again, in one call: on a post's first day after 6 hours (`check_first_day_hours`), later after 3 days (`check_later_days`), both set in Modules > Settings. The picture's address works for about 4 days: with more days, pictures can be missing until the next visit. A post whose hashtag was taken out goes at once. One Instagram no longer finds is off the public page (`missing_since`) and admins see it as *Deleted*; its record and its own status stay. It is asked about once more at a visit 24 hours later (`check_missing_hours`, set there too): found, it is back; not found (`gone_at`), its text and picture address are emptied, and only Fetch now asks again. `social-engagement:prune` deletes it with the other old posts. Only Instagram's answer about the post itself counts as not found (code 10 "not a valid organic media" when it was deleted or made private, or code 100 naming `media_id`): when the account can't be read, nothing changes.
4. An organisation's admin can press **Fetch now**: `Jobs\FetchPostsJob` reads all its posts again, 50 in a call. How often is set in Modules > Settings: `fetch_times_per_day` (4) and `fetch_gap_minutes` (30).
5. *Show* and *Hide* count for the whole event: when it got another hashtag (it was moved to a later day and its own was taken meanwhile) and a post has both, both places change. After *Show* of a post that was ever reported, also when *Hide* had closed the report, `checked_at` on the place keeps a later report from hiding the post, until its text changes.

A mention in a comment, or a tag on the photo only, doesn't count.

## API
`/api/social-engagement/v1/public/`

| Call | Gives |
|---|---|
| `GET events/{uid}/gallery?page=1` | `how_to`, `posts` (12), `total`, `page`, `last_page`, `report_reasons`, `fetched_at`; **null: show no gallery** |
| `GET organisations/{uid}/gallery?page=1` | The same, without `how_to` |
| `POST posts/{uid}/report` | Signed in only. `reason` (one of `report_reasons`), `note` (optional) |

A post has `media_url` (the picture: a video's cover, the first of several), `type` (`image`, `video`, `album`), `source` (`instagram`), `likes` (null: hidden by the person), `comments` and `fetched_at`. Always show a link to the original and *Report*.

## Tables
`social_accounts`, `social_galleries`, `social_hashtags`, `social_posts`, `social_post_placements` (where a post shows), `social_post_reports`. The words of the statuses are master data lists.
