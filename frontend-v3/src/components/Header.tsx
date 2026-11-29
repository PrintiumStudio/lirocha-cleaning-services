import {Cta} from './ui';
import AnimatedBrand from './AnimatedBrand';
export default function Header(){return <header><nav aria-label="Main navigation"><AnimatedBrand/><div><a href="#services">Services</a><a href="#about">About</a><a href="#areas">Service Areas</a><Cta className="btn" href="#quote">Free Quote</Cta></div></nav></header>;}
