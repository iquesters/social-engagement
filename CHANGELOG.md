# Changelog

All notable changes to `iquesters/social-engagement` are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added (2 Jan): a photo screen for the hall
- **An event's gallery photos on the TV or projector in the hall**, at `/screen/{key}/photos`. No sign-in: the key is the one of the event's own screen (event module, *Screens*), so a new address there changes this one too. Organisers open it in *Manage events* > the event > *Feedback* > *Photo screen*.
- **The newest 40 photos float up**, each in its own shape, with the Instagram name, the likes and the comments (the numbers of the last read, as on the event's page); a video shows its cover. Five columns, three on a screen that stands upright.
- **The page asks for changes every 15 seconds.** A new photo is big in the middle for 5 seconds with party poppers, then it joins the others. One that was hidden leaves.
- **At the top** the event's picture, name, date and organiser, and how to post ("Post on Instagram with @... #... and your photo shows here."); a cancelled event no longer asks for photos. Light or dark, as chosen for the event's screen.
- **Nothing there (404)** for a draft, for an event without *Screens*, and when the organisation shows no gallery.
- Needs event 1.20. No new table, column or setting.

### Changed (28 Dec): the message through a hook
- **A reported post fires foundation's hook `social-engagement.post.reported`, and the email to the admins is declared with `Messages`**, instead of calling `iquesters/notifications` itself. They get the same email as before, marked *Recommended* in *Notification settings*.
- Needs foundation 2.9; with `iquesters/notifications`, 1.5.

### Fixed (26 Dec): Show after Hide
- **A reported post that was hidden and then shown again** stays shown when someone reports it again: the admins are only told, as after *Show* alone. Before, the next report hid it again.

### Changed (26 Dec): one more setting, one more log line
- **How long a post Instagram no longer finds keeps its text and picture** is a super-admin's setting now (`check_missing_hours`, 24 as before).
- **A message to the webhook with a wrong signature is written in the log.** With a wrong app secret in the settings no posts come, and nothing said why.

### Added (23 Dec): photo galleries from Instagram
- **A gallery for each event.** People write the platform's Instagram name, the event's hashtag and, when the organiser gave one, their Instagram name in the caption; Meta tells us at once (a webhook, nothing asks on a timer) and the post shows on the event's page. An organisation's gallery has the posts of all its public events.
- **A hashtag for each event**, made from its title and year, never shared by two events at once. It can't be changed.
- **Connect Instagram** through Facebook's own page: once, by a super-admin, for the platform's account; organisers connect nothing. The access is stored encrypted; disconnecting deletes it.
- **New posts show straight away**, or wait for approval (a setting of each organisation). Hidden posts stay hidden.
- **Likes and comments** of each post, a video's cover, the first of several pictures, and when it was last read. 12 posts at a time.
- **Fetch now** for an organisation's admins reads its posts again; a super-admin sets how often (`fetch_times_per_day` 4, `fetch_gap_minutes` 30).
- **Report** on every post, for people who are signed in: it is hidden until an admin has looked, and the admin sees who reported it.
- **Only matching posts are saved**, and no copy of a photo or video: only Instagram's address, made fresh when someone opens the page after 6 hours or, after the first day, 3 days (a super-admin sets both: `check_first_day_hours`, `check_later_days`). A post whose hashtag was taken out then goes here too; one deleted on Instagram leaves the event's page, and admins see it as "Deleted", a day later without its text and picture.
- API for the website and the app: `/api/social-engagement/v1/public/...`.
- Settings (Modules > Settings), everything off until a super-admin switches it on.
