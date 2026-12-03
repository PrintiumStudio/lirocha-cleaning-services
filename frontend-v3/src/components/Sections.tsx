import {cities,services} from '../content';
import {Cta,Tile} from './ui';
import './Hero.css';
import './PremiumSections.css';
export function Hero(){
 return <section className="hero lr-editorial-hero" aria-labelledby="lr-home-title">
  <div className="wrap lr-home-hero__inner">
   <div className="lr-editorial-hero__copy">
    <p className="eyebrow">Cleaning services in Southern New Hampshire</p>
    <h1 id="lr-home-title">A cleaner home.<br/>A happier life.</h1>
    <p className="lr-editorial-hero__description">Professional cleaning for homes and businesses. Start with a room-by-room estimate or tell us what you need.</p>
    <div className="lr-editorial-hero__actions">
     <Cta className="btn lr-home-primary" href="#estimate">Build your 3D estimate</Cta>
     <Cta className="btn lr-home-secondary" $secondary href="#quote">Get a free quote</Cta>
    </div>
    <a className="lr-home-call" href="tel:+16034063799">Call (603) 406-3799</a>
   </div>
   <div className="lr-home-hero__visual">
    <img className="lr-home-hero__photo" src="/assets/images/premium-home.webp" alt="Illustrative photo of a New England home at dusk" width={582} height={435} fetchPriority="high" decoding="async"/>
    <div className="lr-editorial-hero__brand"><img src="/logo.jpg" alt="Original Li Rocha Cleaning Services logo" decoding="async"/></div>
   </div>
  </div>
 </section>;
}
export function Services(){return <section id="services" className="lr-premium-services" aria-labelledby="lr-services-title"><div className="wrap"><div className="lr-section-heading"><p className="eyebrow">What we do</p><h2 id="lr-services-title">Cleaning for every kind of day.</h2></div><div className="lr-service-grid">{services.map(s=><Tile key={s.title} className="tile lr-service-card"><span aria-hidden="true" className="lr-service-icon">{s.icon}</span><h3>{s.title}</h3><p>{s.description}</p></Tile>)}</div><div className="lr-services-action"><Cta className="btn" href="#quote">Request a free quote</Cta></div></div></section>;}
export function About(){return <section id="about" className="soft lr-premium-about" aria-labelledby="lr-about-title"><div className="wrap"><div><p className="eyebrow">About Li Rocha</p><h2 id="lr-about-title">Care for the spaces you call home.</h2></div><div className="lr-about-copy"><p>Li Rocha Cleaning Services is focused on helping customers enjoy clean, welcoming spaces. Tell us about your property, priorities and preferred schedule so we can discuss the right cleaning plan for you.</p><Cta className="btn" href="#quote">Let's talk about your cleaning needs</Cta></div></div></section>;}
export function ServiceAreas(){return <section id="areas" className="lr-premium-areas" aria-labelledby="lr-areas-title"><div className="wrap"><div className="lr-section-heading"><p className="eyebrow">Local service</p><h2 id="lr-areas-title">Serving Southern New Hampshire.</h2></div><ul className="lr-area-grid">{cities.map(city=><li key={city}><span aria-hidden="true" className="lr-area-dot"/>{city}</li>)}</ul></div></section>;}
export function Footer(){return <footer className="lr-premium-footer"><div className="wrap"><div className="lr-footer-grid"><div className="lr-footer-brand"><a href="#home" aria-label="Li Rocha Cleaning Services home"><img src="/logo.jpg" alt="Original Li Rocha Cleaning Services logo" loading="lazy" decoding="async"/></a><p>Li Rocha Cleaning Services</p><p>Southern New Hampshire</p></div><nav className="lr-footer-nav" aria-label="Footer navigation"><h2>Quick links</h2><ul><li><a href="#home">Home</a></li><li><a href="#services">Services</a></li><li><a href="#about">About Us</a></li><li><a href="#areas">Service Areas</a></li><li><a href="#quote">Free Quote</a></li></ul></nav><div className="lr-footer-contact"><h2>Contact us</h2><ul><li><a href="tel:+16034063799">Phone: (603) 406-3799</a></li><li><a href="mailto:contact@lirochacleaningservices.com">contact@lirochacleaningservices.com</a></li><li><a href="https://wa.me/16034063068">WhatsApp: (603) 406-3068</a></li></ul></div></div><div className="lr-footer-areas"><h2>Service areas</h2><ul>{cities.map(city=><li key={city}>{city}</li>)}</ul></div><p className="lr-footer-copyright">© 2026 Li Rocha Cleaning Services · New Hampshire</p></div></footer>;}
