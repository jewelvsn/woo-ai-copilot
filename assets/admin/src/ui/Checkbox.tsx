import { forwardRef } from '@wordpress/element';
import type { InputHTMLAttributes } from 'react';
import { cn } from '../lib/cn';

export interface CheckboxProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> {}

const Checkbox = forwardRef<HTMLInputElement, CheckboxProps>(
  ({ className, ...props }, ref) => (
    <input
      type="checkbox"
      ref={ref}
      className={cn(
        'wac-h-4 wac-w-4 wac-shrink-0 wac-rounded wac-border wac-border-primary wac-ring-offset-background focus-visible:wac-outline-none focus-visible:wac-ring-2 focus-visible:wac-ring-ring focus-visible:wac-ring-offset-2 disabled:wac-cursor-not-allowed disabled:wac-opacity-50 wac-accent-primary',
        className
      )}
      {...props}
    />
  )
);
Checkbox.displayName = 'Checkbox';

export { Checkbox };