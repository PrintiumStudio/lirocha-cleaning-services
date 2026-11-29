import styled, {css} from "styled-components";
const cta = css<{ $secondary?: boolean }>`display:inline-block;background:${p=>p.$secondary?p.theme.white:p.theme.green};color:${p=>p.$secondary?p.theme.navy:p.theme.white};padding:15px 24px;border-radius:8px;text-decoration:none;font-weight:750;border:${p=>p.$secondary?"1px solid "+p.theme.border:"0"};font-size:1rem;cursor:pointer`;
export const Cta=styled.a<{ $secondary?: boolean }>`${cta}`;
export const Submit=styled.button<{ $secondary?: boolean }>`${cta}; &:disabled { cursor:wait; opacity:.75; }`;
export const Tile=styled.article`border:1px solid #dce5e0;border-radius:15px;padding:30px;background:${p=>p.theme.white}`;
export const CarouselControl=styled.button`border:1px solid ${p=>p.theme.border};border-radius:8px;background:${p=>p.theme.white};color:${p=>p.theme.navy};min-height:44px;min-width:44px;padding:8px 12px;font:inherit;font-size:.9rem;font-weight:650;cursor:pointer;&[aria-pressed="true"]{background:${p=>p.theme.green};color:${p=>p.theme.white};border-color:${p=>p.theme.white}}&:focus-visible{outline:3px solid #ffdc73;outline-offset:3px}`;
