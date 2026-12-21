import DropdownMenu from './DropdownMenu';

// Model the document capture -> React handler -> document bubble ordering.
// Flush each state update immediately to cover the opening-event race.
type Listener = (event: any) => void;

describe('DropdownMenu event ordering', () => {
    const listeners = new Map<string, Set<Listener>>();
    const previousDocument = Object.getOwnPropertyDescriptor(globalThis, 'document');
    const listenerKey = (name: string, capture = false) => `${name}:${capture}`;
    const add = (name: string, listener: Listener, capture = false) => {
        const key = listenerKey(name, capture);
        if (!listeners.has(key)) listeners.set(key, new Set());
        listeners.get(key)!.add(listener);
    };
    const remove = (name: string, listener: Listener, capture = false) => {
        listeners.get(listenerKey(name, capture))?.delete(listener);
    };
    const dispatch = (name: string, event: any, handler = () => {}) => {
        Array.from(listeners.get(listenerKey(name, true)) || []).forEach((fn) => fn(event));
        handler();
        Array.from(listeners.get(listenerKey(name)) || []).forEach((fn) => fn(event));
    };

    beforeEach(() => {
        listeners.clear();
        Object.defineProperty(globalThis, 'document', {
            configurable: true,
            value: { addEventListener: add, removeEventListener: remove },
        });
    });

    afterEach(() => {
        if (previousDocument) Object.defineProperty(globalThis, 'document', previousDocument);
        else Reflect.deleteProperty(globalThis, 'document');
    });

    const createMenu = () => {
        const props = { children: null, renderToggle: () => 'toggle' };
        const menu = new DropdownMenu(props);
        const inside = {};
        const element = { clientWidth: 192, style: { left: '' } };
        Object.assign(menu.menu, { current: element });
        Object.assign(menu.root, { current: { contains: (target: unknown) => target === inside } });
        menu.setState = ((update: any) => {
            const previous = menu.state;
            menu.state = { ...previous, ...(typeof update === 'function' ? update(previous, props) : update) };
            menu.componentDidUpdate(props, previous);
        }) as typeof menu.setState;
        return { menu, inside, element };
    };

    it('does not close on the contextmenu event that opens it', () => {
        const { menu, element } = createMenu();
        dispatch('contextmenu', { button: 2 }, () => menu.triggerMenu(300));
        expect(menu.state.visible).toBe(true);
        expect(element.style.left).toBe('108px');
        dispatch('contextmenu', { button: 2 }, () => menu.triggerMenu(400));
        expect(menu.state.visible).toBe(true);
        expect(element.style.left).toBe('208px');
    });

    it('closes the old menu when another row is right-clicked', () => {
        const first = createMenu().menu;
        const second = createMenu().menu;
        dispatch('contextmenu', { button: 2 }, () => first.triggerMenu(300));
        dispatch('contextmenu', { button: 2 }, () => second.triggerMenu(400));
        expect(first.state.visible).toBe(false);
        expect(second.state.visible).toBe(true);
    });

    it('keeps the normal toggle working and dismisses on outside click or Escape', () => {
        const { menu, inside } = createMenu();
        const click = { target: inside, button: 0, clientX: 300, preventDefault: () => {} };
        dispatch('click', click, () => menu.onClickHandler(click as any));
        expect(menu.state.visible).toBe(true);
        dispatch('click', click, () => menu.onClickHandler(click as any));
        expect(menu.state.visible).toBe(false);
        menu.triggerMenu(300);
        dispatch('click', click);
        expect(menu.state.visible).toBe(true);
        dispatch('click', { button: 0, target: {} });
        expect(menu.state.visible).toBe(false);
        menu.triggerMenu(300);
        dispatch('keydown', { key: 'Enter' });
        expect(menu.state.visible).toBe(true);
        dispatch('keydown', { key: 'Escape' });
        expect(menu.state.visible).toBe(false);
    });

    it('removes all document listeners when unmounted', () => {
        const { menu } = createMenu();
        menu.triggerMenu(300);
        menu.componentWillUnmount();
        expect(Array.from(listeners.values()).every((set) => set.size === 0)).toBe(true);
    });
});
