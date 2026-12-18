import { inject, provide, reactive, type InjectionKey } from 'vue';
import type { Resolver } from '@/types';

export interface RenderCtx {
  mode: 'edit' | 'play' | 'thumb';
  resolve: Resolver;
  state: { teacher: boolean; toggled: Record<string, boolean>; revealAll: number; resetAll: number };
  nav: (action: string, target?: string) => void;
  notify: (msg: string) => void;
  record: (compId: string, result: any) => void;
}

const KEY: InjectionKey<RenderCtx> = Symbol('pluto-render');

export function provideRender(ctx: RenderCtx) {
  provide(KEY, ctx);
  return ctx;
}

export function useRender(): RenderCtx {
  return inject(KEY, {
    mode: 'thumb',
    resolve: () => null,
    state: reactive({ teacher: false, toggled: {}, revealAll: 0, resetAll: 0 }),
    nav: () => {},
    notify: () => {},
    record: () => {},
  });
}
