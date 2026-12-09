import { createTheme } from '@cscro8/ui/theme';

/** Light / dark / system appearance (shared implementation in @cscro8/ui); the inline script in app.blade.php applies it before first paint. */
export const useTheme = createTheme('ipcrs-theme');
