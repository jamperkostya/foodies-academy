// src/types/article.ts

import type { Review } from './review';
import type { Seo } from './seo';

// A news item (post type "news") or a blog post (ordinary posts) as the Laravel API returns it.
export interface Article {
  id: number;
  slug: string;
  title: string;
  excerpt: string;
  category: string;
  tags: string[];
  image: string; // "" when the post has no featured image
  imageLarge: string; // the same cover in full size
  date: string; // "2022-11-18"
  publishedAt: string; // ISO 8601, "2022-11-18T10:00:00+00:00"
  updatedAt: string; // ISO 8601, the last edit of this language's text
  dateText: string; // "18 ноября 2022"
  author: { slug: string; name: string };
  readTime: number; // minutes
  commentCount: number;
  views: number; // on the site
  // Only in GET /api/{news|blog}/{slug}:
  content?: string; // HTML
  comments?: Review[];
  seoText?: string;
  seo?: Seo | null;
  translations?: Partial<Record<'ru' | 'en', string>>; // its slug in each language it is published in
}
