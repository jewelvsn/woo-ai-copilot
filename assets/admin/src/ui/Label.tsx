import { forwardRef } from '@wordpress/element';
import type { LabelHTMLAttributes } from 'react';
import { cn } from '../lib/cn';

export interface LabelProps extends LabelHTMLAttributes<HTMLLabelElement> {}

const Label = forwardRef<HTMLLabelElement, LabelProps>(
  ({ className, ...props }, ref) => (
    <label
      ref={ref}
      className={cn(
        'wac-text-sm wac-font-medium wac-leading-none peer-disabled:wac-cursor-not-allowed peer-disabled:wac-opacity-70',
        className
      )}
      {...props}
    />
  )
);
Label.displayName = 'Label';

export { Label };