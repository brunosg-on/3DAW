CREATE TABLE `reservation_slots` (
	`id` int AUTO_INCREMENT NOT NULL,
	`confirmationCode` varchar(16) NOT NULL,
	`bedId` varchar(64) NOT NULL,
	`stayDate` date NOT NULL,
	CONSTRAINT `reservation_slots_id` PRIMARY KEY(`id`),
	CONSTRAINT `reservation_bed_date_unique` UNIQUE(`bedId`,`stayDate`)
);
--> statement-breakpoint
CREATE TABLE `reservations` (
	`confirmationCode` varchar(16) NOT NULL,
	`guestName` varchar(120) NOT NULL,
	`guestEmail` varchar(320) NOT NULL,
	`roomId` varchar(48) NOT NULL,
	`bedId` varchar(64),
	`bookingType` enum('bed','room') NOT NULL,
	`checkIn` date NOT NULL,
	`checkOut` date NOT NULL,
	`days` int NOT NULL,
	`guestCount` int NOT NULL,
	`totalCents` int NOT NULL,
	`status` enum('pending_payment','cancelled','expired') NOT NULL DEFAULT 'pending_payment',
	`holdExpiresAt` timestamp NOT NULL,
	`createdAt` timestamp NOT NULL DEFAULT (now()),
	CONSTRAINT `reservations_confirmationCode` PRIMARY KEY(`confirmationCode`)
);
--> statement-breakpoint
CREATE INDEX `reservation_slot_code_idx` ON `reservation_slots` (`confirmationCode`);--> statement-breakpoint
CREATE INDEX `reservation_email_created_idx` ON `reservations` (`guestEmail`,`createdAt`);