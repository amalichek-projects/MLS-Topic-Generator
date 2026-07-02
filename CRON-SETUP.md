# Plesk Cron Setup

Because the directory may be password protected, use Plesk:

```text
Scheduled Tasks → Run a PHP script
```

Script:

```text
public_html/tools/topic-generator/cron.php
```

Arguments:

```text
key=YOUR_CRON_KEY
```

Recommended schedule:

```text
Every 4 hours
Topics per run: 1
```

This creates natural posting times instead of 4-5 topics with the same timestamp.

The cron key appears on the dashboard under Cron Controls after Settings are saved.
