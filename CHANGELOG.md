# Changelog

All notable changes to `iquesters/social-engagement` are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added (23 Dec): Instagram galleries
- **A gallery for each event.** People tag the platform's account on their photo and write the organiser's Instagram name and the event's hashtag in the caption; the post then shows on the event's page. An organisation's gallery has the posts of all its public events.
- **A hashtag for each event**, made from its title and year, never shared by two events at once. Organisers can change it; posts with the old one still count.
- **Connect Instagram** through Facebook's own page: needed once for the platform's account, optional for an organisation. The access is stored encrypted; disconnecting deletes it.
- **New posts show straight away**, or wait for approval (a setting of each organisation). Hidden posts stay hidden.
- **Report** on every post, for people who are signed in: it is hidden until an admin has looked, and the admin sees who reported it.
- **Only matching posts are saved**, and no copy of a photo or video: only Instagram's address, made fresh at each reading. A post deleted on Instagram, or whose hashtag was taken out, goes here too.
- API for the website and the app: `/api/social-engagement/v1/public/...`.
- Settings (Modules > Settings), everything off until a super-admin switches it on.
