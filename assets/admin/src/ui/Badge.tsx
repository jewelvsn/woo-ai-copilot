import type { HTMLAttributes } from 'react';
import { cn } from '../lib/cn';

export interface BadgeProps extends HTMLAttributes<HTMLDivElement> {
  variant?: 'default' | 'secondary' | 'destructive' | 'outline' | 'success' | 'warning';
}

function Badge({ className, variant = 'default', ...props }: BadgeProps) {
  return (
    <div
      className={cn(
        'wac-badge wac-inline-flex wac-items-center wac-rounded-full wac-border wac-px-2.5 wac-py-0.5 wac-text-xs wac-font-semibold wac-transition-colors',
        {
          'wac-border-transparent wac-bg-primary wac-text-primary-foreground': variant === 'default',
          'wac-border-transparent wac-bg-secondary wac-text-secondary-foreground': variant === 'secondary',
          'wac-border-transparent wac-bg-destructive wac-text-destructive-foreground': variant === 'destructive',
          'wac-text-foreground wac-border-border': variant === 'outline',
          'wac-border-transparent wac-bg-success-soft wac-text-success-soft-foreground': variant === 'success',
          'wac-border-transparent wac-bg-warning-soft wac-text-warning-soft-foreground': variant === 'warning',
        },
        className
      )}
      {...props}
    />
  );
}

export { Badge };