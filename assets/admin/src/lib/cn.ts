import { clsx, type ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/**
 * Merge Tailwind CSS classes with conflict resolution.
 * Configured for the `wac-` prefix used in tailwind.config.cjs.
 */
const twMerge = extendTailwindMerge({ prefix: 'wac-' });

export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}
