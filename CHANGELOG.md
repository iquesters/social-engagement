# Changelog

All notable changes to `iquesters/social-engagement` are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added (23 Dec): photo galleries from Instagram
- **A gallery for each event.** People write the platform's Instagram name, the organiser's and the event's hashtag in the caption; Meta tells us at once (a webhook, nothing asks on a timer) and the post shows on the event's page. An organisation's gallery has the posts of all its public events.
- **A hashtag for each event**, made from its title and year, never shared by two events at once. Organisers can change it; posts with the old one still count.
- **Connect Instagram** through Facebook's own page: once, by a super-admin, for the platform's account; organisers connect nothing. The access is stored encrypted; disconnecting deletes it.
- **New posts show straight away**, or wait for approval (a setting of each organisation). Hidden posts stay hidden.
- **Likes and comments** of each post, a video's cover, the first of several pictures, and when it was last read. 12 posts at a time.
- **Fetch now** for an organisation's admins reads its posts again; a super-admin sets how often (`fetch_times_per_day` 4, `fetch_gap_minutes` 30).
- **Report** on every post, for people who are signed in: it is hidden until an admin has looked, and the admin sees who reported it.
- **Only matching posts are saved**, and no copy of a photo or video: only Instagram's address, made fresh when someone opens the page after some hours or, after the first day, 3 days. A post deleted on Instagram, or whose hashtag was taken out, then goes here too.
- API for the website and the app: `/api/social-engagement/v1/public/...`.
- Settings (Modules > Settings), everything off until a super-admin switches it on.
