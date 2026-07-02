# MLSForums Topic Generator v4.1.0

See `MLSFORUMS-V3-5-11-IMAGE-OG-FIX.md` for the latest current-news image and selection improvements.

# Install MLSForums Topic Generator

## 1. Upload files

Upload/extract everything into:

```text
/public_html/tools/topic-generator/
```

## 2. Create database

Create a MySQL database in Plesk/phpMyAdmin.

Import:

```text
sql/schema.sql
```

## 3. Create config

Copy:

```text
app/config.example.php
```

to:

```text
app/config.php
```

Edit database credentials and `app_key`.

Generate an app key if needed:

```bash
php -r "echo bin2hex(random_bytes(32));"
```

## 4. Create generator admin login

Open:

```text
https://mlsforums.com/tools/topic-generator/install.php
```

Create a generator admin login. This is separate from Invision members.

## 5. Settings

Go to Settings and enter:

```text
Invision Community URL:
https://mlsforums.com

Invision REST API Key:
Paste your MLSForums API key

OpenAI API Key:
Paste your OpenAI API key

Author Member IDs:
3,4,5,6,7,8,9

Generation Mode:
OpenAI

Posting Mode:
Post to Invision Approval Queue

OpenAI failure behavior:
Stop generation

Topics per run:
1

Word count:
700-900
```

Save.

## 6. Sync forums

Click:

```text
Sync forums from Invision
```

Then run:

```text
sql/mlsforums-v1-setup.sql
```

That will populate author personas and add common MLS-focused forum rules after your forum list has been synced.

## 7. Review forum rules

After running the SQL, go back to Settings and review Forum Intelligence. Disable parent/category forums that should not receive topics.


## V1.1 Approval Queue Note

For MLSForums, Approval Queue mode now sends `hidden=1` to Invision when creating topics. In Invision REST content state values:

- `hidden=0` = published / unhidden
- `hidden=1` = pending moderator approval
- `hidden=-1` = hidden as if hidden by a moderator

This is intentionally different from the older hidden-review workflow. Keep the publisher accounts in a group that requires approval, and also keep Posting Mode set to `post_approval`.
