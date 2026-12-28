// src/types/review.ts

// A recipe review or an article comment. Comments have no rating.
export interface Review {
	// WordPress comment id: what a reply answers. Not set on a review posted just now.
	id?: number;
	name: string;
	date: string;
	// ISO date, for the structured data. Not set on a review posted just now.
	publishedAt?: string;
	text: string;
	// Out of 5.
	rating?: number;
	// Set on a reply: the name of the author it answers. Replies follow their thread.
	replyTo?: string;
}
