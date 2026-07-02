-- MLSForums V1.3 status cleanup
-- Fixes rows that were saved with a blank/unknown status because an unsupported enum value was used.

UPDATE topic_drafts
SET status = 'approval_queue', error_message = NULL
WHERE (status IS NULL OR status = '')
  AND remote_topic_id IS NOT NULL
  AND remote_topic_id <> '';

UPDATE topic_drafts
SET status = 'draft'
WHERE (status IS NULL OR status = '')
  AND (remote_topic_id IS NULL OR remote_topic_id = '');
