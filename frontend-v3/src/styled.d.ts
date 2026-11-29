import 'styled-components';
import type {BrandTheme} from './theme';
declare module 'styled-components' { export interface DefaultTheme extends BrandTheme {} }
