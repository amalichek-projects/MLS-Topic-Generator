# Invision REST API Setup for MLSForums

In AdminCP:

```text
System → REST & OAuth → API Keys
```

Create or edit the MLSForums topic-generator key.

Required permissions:

## Forums

Enable:

```text
GET /forums/forums
GET /forums/forums/{id}
```

## Topics

Enable:

```text
GET  /forums/topics
POST /forums/topics
GET  /forums/topics/{id}
POST /forums/topics/{id}
GET  /forums/topics/{id}/posts
```

`POST /forums/topics/{id}` is required so the generator can update an existing topic after you edit it in the dashboard without creating duplicates.

## Posts

Recommended for future features:

```text
GET  /forums/posts
GET  /forums/posts/{id}
POST /forums/posts
POST /forums/posts/{id}
```

## Approval Queue

The generator does not force a hidden flag for approval mode. It posts normally as the selected author.

To make topics land in the Invision approval queue, put the author accounts in a group where:

```text
Require approval before content shows = YES
Bypass content moderation = NO
```
