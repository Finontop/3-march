-- ════════════════════════════════════════════════════════════════
--  BizBoost — Seller Dashboard Cloud Sync
--  Run this ONCE on your MySQL server (same DB as buyer schema).
-- ════════════════════════════════════════════════════════════════

SET NAMES utf8mb4;

-- ── seller_details ───────────────────────────────────────────────
--  Stores the extended profile fields that currently live only in
--  localStorage('sellerDetails'). One row per seller — upserted
--  every time the seller saves onboard.html.
-- ────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS seller_details (
  id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  seller_id        INT UNSIGNED  NOT NULL,
  business_type    VARCHAR(100)  NOT NULL DEFAULT '',
  gst_number       VARCHAR(20)   NOT NULL DEFAULT '',
  employees        VARCHAR(50)   NOT NULL DEFAULT '',
  annual_turnover  VARCHAR(100)  NOT NULL DEFAULT '',
  products_offered TEXT                   DEFAULT NULL,
  updated_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                          ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_seller (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ── seller_reports ───────────────────────────────────────────────
--  Stores every AI analysis result so any device can restore the
--  last report without re-running (= credits saved).
--  Only the last 10 reports per seller are kept (pruned by API).
-- ────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS seller_reports (
  id                  INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  seller_id           INT UNSIGNED      NOT NULL,
  strategy_json       MEDIUMTEXT                 DEFAULT NULL,
  competitors_json    MEDIUMTEXT                 DEFAULT NULL,
  top_competitor_json TEXT                       DEFAULT NULL,
  competitor_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  keyword_count       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  run_label           VARCHAR(80)       NOT NULL DEFAULT '',
  created_at          TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_seller_time (seller_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ════════════════════════════════════════════════════════════════
--  QUICK REFERENCE
--
--  See all reports for a seller:
--    SELECT id, run_label, competitor_count, keyword_count, created_at
--    FROM seller_reports WHERE seller_id = 7 ORDER BY created_at DESC;
--
--  How many analyses has each seller run?
--    SELECT seller_id, COUNT(*) AS runs FROM seller_reports GROUP BY seller_id;
-- ════════════════════════════════════════════════════════════════
