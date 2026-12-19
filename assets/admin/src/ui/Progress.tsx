import { forwardRef } from '@wordpress/element';
import type { ComponentPropsWithoutRef, ElementRef } from 'react';
import * as ProgressPrimitive from '@radix-ui/react-progress';
import { cn } from '../lib/cn';

const Progress = forwardRef<
  ElementRef<typeof ProgressPrimitive.Root>,
  ComponentPropsWithoutRef<typeof ProgressPrimitive.Root>
>(({ className, value = 0, ...props }, ref) => {
  const percentage = Math.min(100, Math.max(0, value ?? 0));

  return (
    <ProgressPrimitive.Root
      ref={ref}
      value={percentage}
      className={cn('wac-relative wac-h-2 wac-w-full wac-overflow-hidden wac-rounded-full wac-bg-secondary', className)}
      {...props}
    >
      <ProgressPrimitive.Indicator
        className="wac-h-full wac-w-full wac-bg-primary wac-transition-transform"
        style={{ transform: `translateX(-${100 - percentage}%)` }}
      />
    </ProgressPrimitive.Root>
  );
});
Progress.displayName = 'Progress';

export { Progress };