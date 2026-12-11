import { ComponentFixture, TestBed } from '@angular/core/testing';
import { VisibilitySelector } from './visibility-selector';

describe('VisibilitySelector', () => {
  let component: VisibilitySelector;
  let fixture: ComponentFixture<VisibilitySelector>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [VisibilitySelector],
    }).compileComponents();

    fixture = TestBed.createComponent(VisibilitySelector);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
