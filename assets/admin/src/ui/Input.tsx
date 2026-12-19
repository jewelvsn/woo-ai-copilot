import { forwardRef } from '@wordpress/element';
import type { InputHTMLAttributes } from 'react';
import { cn } from '../lib/cn';

export interface InputProps extends InputHTMLAttributes<HTMLInputElement> {}

const Input = forwardRef<HTMLInputElement, InputProps>(
  ({ className, type, ...props }, ref) => {
    return (
      <input
        type={type}
        className={cn(
          'wac-flex wac-h-9 wac-w-full wac-rounded-md wac-border wac-border-input wac-bg-background wac-px-3 wac-py-2 wac-text-sm wac-ring-offset-background file:wac-border-0 file:wac-bg-transparent file:wac-text-sm file:wac-font-medium placeholder:wac-text-muted-foreground focus-visible:wac-outline-none focus-visible:wac-ring-2 focus-visible:wac-ring-ring focus-visible:wac-ring-offset-2 disabled:wac-cursor-not-allowed disabled:wac-opacity-50',
          className
        )}
        ref={ref}
        {...props}
      />
    );
  }
);
Input.displayName = 'Input';

export { Input };