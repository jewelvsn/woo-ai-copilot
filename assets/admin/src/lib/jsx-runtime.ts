import { createElement, Fragment } from '@wordpress/element';
import type { ReactNode } from 'react';

type AnyProps = Record<string, unknown> & { children?: ReactNode };

export { Fragment };

/**
 * Minimal automatic JSX runtime backed by wp.element.createElement.
 * Avoids bundling a second React runtime while still allowing the
 * `react-jsx` TypeScript transform.
 */
export function jsx(type: any, props: AnyProps | null, key?: any): any {
  const { children, ...rest } = props || {};
  const finalProps: Record<string, unknown> = { ...rest };
  if (key !== undefined) {
    finalProps.key = key;
  }
  if (children === undefined) {
    return createElement(type, finalProps);
  }
  if (Array.isArray(children)) {
    return createElement(type, finalProps, ...(children as ReactNode[]));
  }
  return createElement(type, finalProps, children as ReactNode);
}

export const jsxs = jsx;
export const jsxDEV = jsx;
