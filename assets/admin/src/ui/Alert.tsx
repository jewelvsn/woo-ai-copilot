import type { HTMLAttributes } from 'react';
import { cn } from '../lib/cn';

export interface AlertProps extends HTMLAttributes<HTMLDivElement> {
  variant?: 'default' | 'destructive' | 'success' | 'warning';
}

function Alert({ className, variant = 'default', ...props }: AlertProps) {
  return (
    <div
      role="alert"
      className={cn(
        'wac-relative wac-w-full wac-rounded-lg wac-border wac-p-4',
        {
          'wac-bg-background wac-text-foreground wac-border-border': variant === 'default',
          'wac-bg-destructive-soft wac-text-destructive-soft-foreground wac-border-destructive-border': variant === 'destructive',
          'wac-bg-success-soft wac-text-success-soft-foreground wac-border-success-border': variant === 'success',
          'wac-bg-warning-soft wac-text-warning-soft-foreground wac-border-warning-border': variant === 'warning',
        },
        className
      )}
      {...props}
    />
  );
}

export { Alert };