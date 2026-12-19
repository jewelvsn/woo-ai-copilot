import { forwardRef } from '@wordpress/element';
import type { SelectHTMLAttributes } from 'react';
import { cn } from '../lib/cn';

export interface SelectProps extends SelectHTMLAttributes<HTMLSelectElement> {}

const Select = forwardRef<HTMLSelectElement, SelectProps>(
  ({ className, children, ...props }, ref) => {
    return (
      <select
        className={cn(
          'wac-flex wac-h-9 wac-w-full wac-items-center wac-justify-between wac-whitespace-nowrap wac-rounded-md wac-border wac-border-input wac-bg-background wac-px-3 wac-py-2 wac-text-sm wac-ring-offset-background placeholder:wac-text-muted-foreground focus-visible:wac-outline-none focus-visible:wac-ring-2 focus-visible:wac-ring-ring focus-visible:wac-ring-offset-2 disabled:wac-cursor-not-allowed disabled:wac-opacity-50 [&>option]:wac-bg-background [&>option]:wac-text-foreground',
          className
        )}
        ref={ref}
        {...props}
      >
        {children}
      </select>
    );
  }
);
Select.displayName = 'Select';

export { Select };