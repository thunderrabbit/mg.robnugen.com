-- A step's param was 32 characters wide, enough for a PHP version or a
-- PHPStan level. An FS step's param names a fact and the value it wants
-- (unattended_upgrades_active=active is 33), and MySQL stored the longer
-- ones cut short without a word. StepTree::PARAM_MAX refuses a param longer
-- than this column; change the two together.
--
-- The params already cut stay cut until the step files are imported again.

ALTER TABLE std_steps
    MODIFY check_param VARCHAR(255) NULL;
