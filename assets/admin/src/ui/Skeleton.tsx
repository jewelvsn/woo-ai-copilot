import type { HTMLAttributes } from 'react';
import { cn } from '../lib/cn';

function Skeleton({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
  return (
    <div
      className={cn('wac-animate-pulse wac-rounded-md wac-bg-muted', className)}
      {...props}
    />
  );
}

export { Skeleton };