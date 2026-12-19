import { forwardRef } from '@wordpress/element';
import type { ButtonHTMLAttributes } from 'react';
import { cn } from '../lib/cn';

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: 'default' | 'primary' | 'destructive' | 'outline' | 'ghost' | 'link';
  size?: 'default' | 'sm' | 'lg' | 'icon';
}

const Button = forwardRef<HTMLButtonElement, ButtonProps>(
  ({ className, variant = 'default', size = 'default', ...props }, ref) => {
    return (
      <button
        className={cn(
          'wac-inline-flex wac-items-center wac-justify-center wac-rounded-md wac-text-sm wac-font-medium wac-transition-colors focus-visible:wac-outline-none focus-visible:wac-ring-2 focus-visible:wac-ring-ring focus-visible:wac-ring-offset-2 disabled:wac-pointer-events-none disabled:wac-opacity-50',
          {
            'wac-bg-primary wac-text-primary-foreground hover:wac-bg-primary-hover': variant === 'primary',
            'wac-bg-secondary wac-text-secondary-foreground hover:wac-bg-accent': variant === 'default',
            'wac-bg-destructive wac-text-destructive-foreground hover:wac-bg-destructive-hover': variant === 'destructive',
            'wac-border wac-border-border wac-bg-background hover:wac-bg-accent hover:wac-text-accent-foreground': variant === 'outline',
            'hover:wac-bg-accent hover:wac-text-accent-foreground': variant === 'ghost',
            'wac-text-primary wac-underline-offset-4 hover:wac-underline': variant === 'link',
            'wac-h-9 wac-px-4 wac-py-2': size === 'default',
            'wac-h-8 wac-rounded-md wac-px-3 wac-text-xs': size === 'sm',
            'wac-h-10 wac-rounded-md wac-px-8': size === 'lg',
            'wac-h-9 wac-w-9': size === 'icon',
          },
          className
        )}
        ref={ref}
        {...props}
      />
    );
  }
);
Button.displayName = 'Button';

export { Button };