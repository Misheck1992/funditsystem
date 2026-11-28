-- Add the page to Loan Information. Grant access through access/give_menu.
-- No role receives permission automatically.
INSERT INTO menuitems (mid,method,label,sortt,show_menu)
SELECT COALESCE((SELECT mid FROM menuitems WHERE LOWER(method)='loan/track' LIMIT 1),(SELECT MIN(id) FROM menu)),
 'Delete_loans/index','Delete Loan',99,'Yes'
WHERE NOT EXISTS (SELECT 1 FROM menuitems WHERE LOWER(method)='delete_loans/index');
