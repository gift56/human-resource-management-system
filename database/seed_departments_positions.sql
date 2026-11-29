-- --------------------------------------------------------
-- HRMS seed data: departments and positions
-- Target: hrms_db (MariaDB 10.x / MySQL 8.x)
--
-- Safe to import multiple times (phpMyAdmin > Import, or CLI):
--   mysql -u root hrms_db < database/seed_departments_positions.sql
--
-- * Departments use INSERT IGNORE against the UNIQUE `name` key.
-- * Positions are linked by department NAME (not hardcoded IDs) and are
--   skipped when the same title already exists in that department.
-- --------------------------------------------------------

START TRANSACTION;

INSERT IGNORE INTO `departments` (`name`, `description`) VALUES
  ('Human Resources',      'Recruitment, onboarding, employee relations, and HR policy.'),
  ('Software Engineering', 'Designs, builds, and maintains software products.'),
  ('Finance',              'Budgeting, accounting, payroll, and financial reporting.'),
  ('Operations',           'Oversees day-to-day business processes and logistics.'),
  ('Marketing',            'Brand, campaigns, content, and market positioning.'),
  ('Sales',                'Drives revenue through customer acquisition and accounts.'),
  ('Customer Support',     'Assists customers with issues, inquiries, and onboarding.'),
  ('Product Management',   'Defines product strategy, roadmap, and priorities.'),
  ('Legal & Compliance',   'Contracts, regulatory compliance, and risk management.'),
  ('IT Infrastructure',    'Internal networks, servers, devices, and security.'),
  ('Quality Assurance',    'Testing, release quality, and process verification.'),
  ('Procurement',          'Vendor sourcing, purchasing, and supplier management.');

INSERT INTO `positions` (`title`, `department_id`, `description`)
SELECT seed.title, d.id, seed.description
FROM (
  SELECT 'HR Officer' AS title, 'Human Resources' AS dept, 'Handles recruitment and employee onboarding.' AS description
  UNION ALL SELECT 'HR Manager',               'Human Resources',      'Leads HR strategy, policy, and employee relations.'
  UNION ALL SELECT 'Software Engineer',        'Software Engineering', 'Develops and maintains application features.'
  UNION ALL SELECT 'Senior Software Engineer', 'Software Engineering', 'Leads technical design and mentors engineers.'
  UNION ALL SELECT 'DevOps Engineer',          'Software Engineering', 'Manages CI/CD pipelines and deployment tooling.'
  UNION ALL SELECT 'Accountant',               'Finance',              'Prepares financial statements and reconciliations.'
  UNION ALL SELECT 'Payroll Specialist',       'Finance',              'Processes salaries, allowances, and deductions.'
  UNION ALL SELECT 'Financial Analyst',        'Finance',              'Analyzes financial data and prepares forecasts.'
  UNION ALL SELECT 'Operations Manager',       'Operations',           'Optimizes operational workflows and resources.'
  UNION ALL SELECT 'Marketing Coordinator',    'Marketing',            'Plans and executes marketing campaigns.'
  UNION ALL SELECT 'Content Writer',           'Marketing',            'Creates marketing and product content.'
  UNION ALL SELECT 'Sales Representative',     'Sales',                'Generates leads and closes deals.'
  UNION ALL SELECT 'Account Executive',        'Sales',                'Manages key client relationships.'
  UNION ALL SELECT 'Support Agent',            'Customer Support',     'Provides front-line customer support.'
  UNION ALL SELECT 'Product Manager',          'Product Management',   'Owns product vision, roadmap, and priorities.'
  UNION ALL SELECT 'Legal Counsel',            'Legal & Compliance',   'Handles contracts, legal matters, and compliance.'
  UNION ALL SELECT 'IT Administrator',         'IT Infrastructure',    'Maintains internal networks, servers, and devices.'
  UNION ALL SELECT 'QA Engineer',              'Quality Assurance',    'Designs and runs manual and automated tests.'
  UNION ALL SELECT 'Procurement Officer',      'Procurement',          'Sources vendors and manages purchase orders.'
) AS seed
INNER JOIN `departments` d ON d.`name` = seed.dept
WHERE NOT EXISTS (
  SELECT 1 FROM `positions` p
  WHERE p.`title` = seed.title AND p.`department_id` = d.id
);

COMMIT;
