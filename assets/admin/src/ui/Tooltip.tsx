import { forwardRef } from '@wordpress/element';
import type { ComponentPropsWithoutRef, ElementRef, ReactNode } from 'react';
import * as TooltipPrimitive from '@radix-ui/react-tooltip';
import { cn } from '../lib/cn';
import { getPortalContainer } from '../lib/portal';

const TooltipProvider = TooltipPrimitive.Provider;

const TooltipContent = forwardRef<
  ElementRef<typeof TooltipPrimitive.Content>,
  ComponentPropsWithoutRef<typeof TooltipPrimitive.Content>
>(({ className, sideOffset = 6, ...props }, ref) => (
  <TooltipPrimitive.Portal container={getPortalContainer()}>
    <TooltipPrimitive.Content
      ref={ref}
      sideOffset={sideOffset}
      className={cn(
        'wac-z-50 wac-overflow-hidden wac-rounded-md wac-bg-foreground wac-px-2.5 wac-py-1.5 wac-text-xs wac-font-medium wac-text-background wac-shadow-md',
        className
      )}
      {...props}
    />
  </TooltipPrimitive.Portal>
));
TooltipContent.displayName = 'TooltipContent';

export interface SimpleTooltipProps {
  label: ReactNode;
  children: ReactNode;
  side?: 'top' | 'right' | 'bottom' | 'left';
}

/**
 * Convenience wrapper used for icon buttons and truncated values.
 */
export function SimpleTooltip({ label, children, side = 'top' }: SimpleTooltipProps) {
  return (
    <TooltipPrimitive.Root>
      <TooltipPrimitive.Trigger asChild>{children}</TooltipPrimitive.Trigger>
      <TooltipContent side={side}>{label}</TooltipContent>
    </TooltipPrimitive.Root>
  );
}

export { TooltipProvider, TooltipContent };