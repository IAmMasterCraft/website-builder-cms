-- Addendum K1: who reads what. Only data, and the same when run twice.
-- The inbox has its own permission from now on. Everyone who can open it today keeps it.
INSERT IGNORE INTO admin_permissions (user_id, permission)
  SELECT user_id, 'enquiries' FROM admin_permissions WHERE permission = 'communications';

-- Emails about messages get a kind of their own in the delivery log (only the contact form sends with a visitor's reply address).
UPDATE email_queue SET kind = 'enquiry' WHERE kind = 'transactional' AND (reply_to IS NOT NULL OR subject LIKE 'Website message: %' OR subject = 'We received your message');

-- Emails about confidential concerns are for super admins only, in the log as well.
UPDATE email_queue SET kind = 'concern' WHERE kind IN ('transactional','enquiry','reply') AND (subject LIKE '%Confidential concern%' OR subject = 'A confidential concern was sent through the website');
UPDATE email_queue q
  JOIN contact_messages m ON m.email = q.to_email AND m.kind = 'concern'
  JOIN contact_replies r ON r.message_id = m.id AND r.subject = q.subject
  SET q.kind = 'concern' WHERE q.kind = 'reply';
