-- Record the user and time of rejection for transport requests.
-- Apply once; existing rows remain NULL until their next rejection.
ALTER TABLE `tr_transport_req`
    ADD COLUMN `rejected_by` VARCHAR(100) NULL,
    ADD COLUMN `rejected_on` DATETIME NULL;
